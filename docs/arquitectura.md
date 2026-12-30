# Arquitectura del MVP — contexto derivado

Referencias: [instrucciones](../AGENTS.md), [dominio](../.ai/rules/kpgroup-domain.md), [decisiones](decisiones-tecnicas.md), [plan operativo](../PLANS.md) y [estado](estado-proyecto.md).
Fuente principal: `fuentes/Documentacion_Proyecto_Mantenimiento_Vias_KPGroup_v1.1.pdf`, secciones 1–3, 7–11, 17–18.

## Alcance y objetivo
App web responsiva de mantenimiento de vías. El supervisor registra operación una sola vez; Esteban revisa y elabora un PDF final aprobado con folio. MVP validado mediante ciclo completo en una planta piloto. Fuera de alcance: facturación, cotizaciones, compras, portal cliente, firma electrónica, app nativa, GIS, Gantt dentro de la aplicación, ERP de almacén, HR y herramientas.

## Stack y convenciones
Laravel 13 + Filament + Spatie Permission + MariaDB, conforme a la especificación; confirmar versiones realmente instaladas. Laravel Filesystem abstrae almacenamiento local de desarrollo y GCS de producción. Recursos Filament estándar y RelationManagers cuando sea viable; Page personalizada para revisión de reporte si se justifica. Priorizar mantenimiento por un solo desarrollador y no introducir arquitectura adicional no requerida.

## Jerarquía física
`Client -> Plant -> {Track -> TrackSection, TrackSwitch}`. Track y TrackSwitch son hermanos de planta; TrackSwitch no contiene tramos. TrackSection pertenece solo a Track; `name` es un identificador operativo manual y no crea relaciones con TrackSwitch ni con extremos físicos nombrados. Servicio pertenece a planta; servicio incluye periodos y asignaciones supervisor-servicio temporales. Actividades/hallazgos/movimientos ligados a periodo. Reporte uno a uno con periodo.

## Autorización
Administrador: acceso técnico. Jefe supervisores/Esteban: operación transversal, alta de materiales, revisión y aprobación. Supervisor: servicios con asignación vigente (pueden coexistir varias), movimientos sobre materiales permitidos; NO alta de materiales. Aplicar control por Policy/Scope y endpoints directos, no solo visibilidad de menús.

## Integridad
`plant_materials` sólo habilita catálogo local. La aclaración RN-INV-001 aprobada
define saldo documental/operativo por Servicio y Material; N/R permanecen
separados, la Planta se deriva del Servicio y no hay transferencia entre
Servicios. Los movimientos se relacionan con su Periodo y el final aprobado de
un Periodo sólo continúa al siguiente consecutivo del mismo Servicio (RN-INV-002).
MV-074 implementa el snapshot único por Periodo; su consumo por el Reporte 1:1
y el estado del Periodo como fuente única de aprobación se aprobaron en el
diseño MV-080, pero la integración todavía no existe. El histórico operativo es completo;
la selección editorial del PDF no altera actividad, avances, evidencias,
cantidades o movimientos. La selección del Reporte debe limitar avances al
Periodo exacto, porque una actividad lógica puede abarcar varios Periodos.

MV-063 agrega la estructura base de `service_material_balances` por Servicio y
Material y `inventory_movements` por Periodo, con FKs restrictivas, cantidades
DECIMAL(14,3), actor, tiempo efectivo y registro, y tipo enumerado en PHP. El
modelo conserva movimientos inmutables y valida coherencia de Servicio y efecto
aritmético; no implementa aún operaciones ni modifica balances al capturar.
La FK al renglón de levantamiento, diferida en MV-063, se agregó mediante la
migración incremental de MV-064-C. La validación de coherencia entre Servicios
es de aplicación, no una restricción compuesta de base de datos.

### MV-064-A — captura del levantamiento inicial

`InventoryLiftingCapture` es la frontera única de lectura/escritura del borrador
y del envío. En cada escritura revalida rol Supervisor, permiso específico,
visibilidad y autorización de operación del Servicio, asignación vigente y
estado activo de Servicio/Planta/Cliente bajo transacción y bloqueos. El formulario
operativo se expone desde la página del Servicio en `/supervisor`; la búsqueda
remota de materiales se limita a resultados activos por código o descripción.
La habilitación local de Planta se muestra como dato, pero no se exige ni se
modifica.

El borrador usa un contador de concurrencia distinto de la revisión funcional.
El envío congela las líneas con snapshots y registra un evento inmutable en la
misma transacción antes de cambiar el estado. Cantidades se validan como decimales
exactos compatibles con `DECIMAL(14,3)`. El permiso
`maintenance.inventory.lifting.capture` se asigna sólo a Supervisor; consulta,
movimientos y ajustes no sustituyen este permiso. No se materializan saldos ni
movimientos en esta etapa.

### MV-064-B — revisión y aprobación administrativa

Desde el detalle de cada Servicio en `/admin`, Administrador y Jefe de
supervisores consultan snapshots enviados, trazabilidad y estado; la pantalla no
edita cantidades. `InventoryLiftingReview` concentra la autorización y las
operaciones transaccionales. Solicitar correcciones registra motivo y actor,
mantiene congelada la revisión y permite al Supervisor asignado abrir una nueva
versión que copia las líneas anteriores. La acción de aprobación congela la
revisión vigente y registra el evento correspondiente. El modelo de eventos no
necesitó cambios de esquema: su clave única ya distingue cada tipo por revisión.
La aprobación no materializa saldos, movimientos, habilitaciones ni Periodos; eso
permanece en MV-064-C.

### MV-064-C — materialización inicial idempotente

`InventoryInitialMaterialization` es la frontera de escritura desde la revisión
administrativa existente del Servicio. Reautoriza Administrador o Jefe de
supervisores, el permiso específico `maintenance.inventory.lifting.materialize`
y la Policy `view` del Servicio. Bloquea Servicio, levantamiento, revisión
vigente, líneas, Periodo y saldos en una transacción; no utiliza la apertura
automática de Periodos. Sólo acepta el primer Periodo abierto, cuyo inicio
coincide con el Servicio.

La operación usa únicamente la revisión aprobada actual, crea un movimiento
inmutable `initial` por línea y vincula el origen con FK nullable única. Actualiza
el saldo Servicio/Material con `BigDecimal`. Repetir una aplicación completa y
consistente no escribe; balances o movimientos preexistentes parciales o
incompatibles se rechazan sin sobrescritura. La transacción revierte el lote ante
cualquier fallo. La UI reutiliza la página administrativa actual y muestra estado,
Periodo y cantidades; no añade navegación ni inventario general. La concurrencia
física debe validarse en MariaDB aislada.

### MV-065 — entradas de inventario

`InventoryEntryRegistration` es la única frontera de escritura de entradas.
Reautoriza el permiso existente `maintenance.inventory.move` y `operate()` del
Servicio; el Supervisor requiere asignación vigente, mientras Administrador y
Jefe conservan las reglas existentes de visibilidad. Exige Servicio, Planta y
Cliente activos y Material global activo; los movimientos operativos no exigen
habilitación previa en `plant_materials`.

La fecha resuelve exactamente un Periodo abierto ya existente del mismo Servicio;
no se invoca la apertura automática ni se crea o cambia un Periodo. Antes de
aceptar la entrada, se verifica que la revisión vigente aprobada tenga su evento
de aprobación y que todas sus líneas cuenten con sus movimientos iniciales y
saldos correspondientes. El servicio bloquea Servicio, catálogo, Periodo, línea
de saldo y actor, suma con `BigDecimal`, inserta el movimiento y actualiza el
saldo en una transacción. N y R conservan balances independientes.

La acción se encuentra en el detalle de Servicio de `/admin` y `/supervisor`; el
RelationManager del Servicio es de sólo lectura y lista entradas, no un Kardex.
El formulario Livewire evita repetir el envío mientras una solicitud está en
proceso, pero el esquema carece de clave de idempotencia para deduplicar una
segunda solicitud independiente. Esa limitación queda para MV-067. La concurrencia
real en MariaDB aislada y la operación manual siguen pendientes.

### MV-066 — salidas de inventario ligadas a actividad

`InventoryExitRegistration` registra una salida positiva contra una actividad
del mismo Servicio. Exige actividad `pending` o `in_progress` no cancelada,
inventario inicial completo, Material global activo, saldo
existente, cantidad disponible y fecha correspondiente a un Periodo abierto
existente. Resuelve Periodo automáticamente, no crea cortes y no cambia el estado,
avance, evidencias ni Programa de la actividad. El movimiento `exit` y el descuento
del saldo existente se confirman juntos con `BigDecimal` y bloqueos dentro de una
transacción. `InventoryInitialMaterializationGuard` conserva un único control de
aplicación inicial compartido con las entradas de MV-065.

En ambos paneles, el encabezado del Relation Manager «Salidas de inventario» ofrece
«Registrar salida de material» sólo cuando el usuario puede operar en ese Servicio.
El historial muestra actividad, material, cantidad, Periodo, actor y observaciones;
no permite editar ni eliminar movimientos. Se reutiliza
`maintenance.inventory.move`. La seguridad concurrente se consolida en MV-067;
entradas y salidas no tienen una clave persistente de idempotencia y dos solicitudes
independientes con los mismos datos se consideran movimientos distintos.

### MV-067 — concurrencia de inventario

Las escrituras canónicas de materialización, entrada, salida y captura que genera
salidas usan transacciones. Materialización, entradas y salidas bloquean primero
la fila del Servicio; las entradas/salidas bloquean además el saldo Servicio/Material
antes de leerlo y calcular el nuevo valor. La materialización conserva la unicidad
por línea aprobada. En operaciones por varios materiales, líneas y balances se
procesan con orden estable por material; captura ordena también sus consumos.
Las transacciones SQL reintentan conflictos transitorios donde la operación es
repetible sin efectos externos. Al agotarse los reintentos, el conflicto se informa
con un mensaje de validación, sin mostrar SQL al operador. La captura con evidencias
no reintenta la operación completa porque incluye almacenamiento de archivos.

La garantía de materialización inicial es idempotente por la línea aprobada. Las
entradas y salidas no poseen identificador persistente de operación; repetir una
solicitud es otra operación válida y no se deduplica por fecha, material o cantidad.
La concurrencia real de filas InnoDB requiere validación en la MariaDB de pruebas
aislada; SQLite sólo acredita los flujos transaccionales funcionales.

### MV-068 — saldo no negativo

La protección existente se mantiene en tres capas: el tipo físico
`DECIMAL(14,3) UNSIGNED` para saldo y saldos de auditoría, validaciones Eloquent con `BigDecimal`
para impedir cantidades negativas o fuera de rango, y operaciones de dominio que
leen el saldo bloqueado y rechazan salidas mayores a la existencia antes de crear
el movimiento. Las escrituras de movimiento y balance se confirman en la misma
transacción; la captura con varios materiales revierte también actividad/avance si
algún consumo no puede aplicarse. No se requiere una migración redundante. La
restricción física y concurrencia deben verificarse en MariaDB/InnoDB aislada.

## Evidencia
Validar tipo/tamaño según parámetros a decidir; corrección de orientación, máximo aproximado 1920 píxeles en el lado largo, WebP ~80%, miniatura. Persistir rutas/metadatos, no blob en MariaDB. La documentación no fija tamaño máximo exacto ni extensiones.

## MV-018 — croquis técnicos privados (17-11-2026)

Los croquis de Vías usan Laravel Filesystem con el disco indicado por
`MAINTENANCE_IMAGE_DISK` (GCS en la configuración autorizada). Se transmiten al
navegador mediante un controlador autenticado y `TrackPolicy::view`; la aplicación
no entrega URLs públicas ni presume que `temporaryUrl()` esté disponible. El
objeto se carga con un nombre UUID generado en servidor y la base de datos guarda
solo disco y ruta.

La validación inspecciona bytes, MIME, extensión, dimensiones, píxeles y tamaño.
El archivo técnico aceptado se almacena sin transformación para preservar toda su
resolución, detalle, color y transparencia; la regla previa de evidencia general
sobre orientación, WebP y miniaturas no se aplica a este tipo documental. El
reemplazo conserva el objeto anterior mientras no exista política de retención.

## MV-027 — frontera de autorización implementada — 2026-11-10

`MaintenanceServiceSupervisor::currentFor(User)` concentra la vigencia inclusiva de una misma fila. El scope explícito `MaintenanceService::visibleTo(?User)` verifica `viewAny`, conserva precedencia Administrador/Jefe y aplica `whereHas` para Supervisor. No hay scope global dependiente de autenticación; los consumidores deben optar por el scope o autorizar por Policy.

`MaintenanceServicePolicy::view` comprueba existencia mediante ese mismo scope; `viewAny` permite un listado vacío al Supervisor con permiso. `create/update` conservan el requisito administrativo y ambos permisos anteriores. No hay Gate/before universal ni cambio de permisos Spatie. `operate(User, Service, permission)` combina consulta, permiso elegido por código servidor y `acceptsNewOperations()` sobre estado persistido/Cliente activo; es una precondición reutilizable, no sustituye las validaciones de cada operación o Periodo ni expone un endpoint.

El Resource usa `visibleTo` para listado, resolución por ID y búsqueda global; carga `plant.client` anticipadamente. Los filtros Cliente/Planta del Supervisor solo ofrecen infraestructura con Servicios autorizados. Los enlaces de tabla y búsqueda llevan a una página `ViewRecord` con infolist de lectura, cuya Policy se reevalúa también al hidratar Livewire. Los enlaces se construyen desde resultados ya filtrados, evitando consultas de autorización por fila. Los identificadores Livewire están bloqueados por Filament; acciones administrativas mantienen autorización servidor y resolución filtrada. Un registro fuera del alcance responde 404, mientras que una acción administrativa sobre un registro accesible responde 403 o no llega a montarse.

La consulta solo muestra nombres informativos de Cliente/Planta; no enlaza a su administración ni concede permisos Core. Las asignaciones se administran exclusivamente en el RelationManager del Servicio por Administrador/Jefe, reutilizando la relación histórica existente; no hay un selector independiente, una segunda autorización por Planta/Cliente ni selección en sesión. Los permisos existentes de los catálogos Core permanecen independientes.

## MV-029 — persistencia del corte operativo — 2026-11-10

`MaintenanceService hasMany MaintenancePeriod`; cada Periodo pertenece a un Servicio y registra un creador (`User`), sin duplicar Planta/Cliente ni propietario Supervisor. Las asignaciones siguen siendo un eje independiente de autorización temporal. `MaintenancePeriodStatus` representa los cinco estados documentados; no ejecuta su flujo ni propaga estados a otras entidades.

Esta capa incluye esquema, casts, validación estructural y conservación histórica; no expone rutas, Resources ni capturas. Antes de exponer Periodos, el flujo deberá comprobar permiso de acción y autorización sobre el Servicio padre usando MV-027. La creación de una fila o su creador no habilita acceso. La validación quincenal de 15 días y continuidad pertenece a la apertura MV-030, por aclaración expresa del responsable; no se generan cortes desde el modelo.

Los futuros inventarios congelados, actividades, hallazgos y reporte del periodo referenciarán su identidad; no se crean relaciones a modelos aún inexistentes ni mecanismos de arrastre. Campos obligatorios, excepciones de fechas, garantías y pendientes se detallan en modelo-datos y decisiones-tecnicas.

## MV-030 — operaciones de aplicación de Periodos — 2026-11-11

`App\MaintenancePeriodLifecycle::open(User $actor, int $serviceId, array $dates)` y `close(User $actor, int $periodId)` son la frontera de escritura controlada. El actor debe provenir de autenticación del servidor; la apertura solo consume `start_date`/`end_date`. La clase está en `app/`, sin añadir directorios arquitectónicos ni dependencias. La Policy descubierta convencionalmente exige permiso de gestión y reutiliza `MaintenanceServicePolicy::view`. Ninguna ruta/Resource expone todavía estas operaciones.

Cada operación bloquea primero el Servicio; cierre bloquea luego el Periodo. Apertura protege Planta/Cliente con locks compartidos y valida las fechas antes de crear. El cierre conserva la excepción aprobada para registros existentes aun con Servicio terminal/Cliente inactivo. El guard del modelo protege actualizaciones de filas cerradas leyendo el estado persistido bajo lock dentro de una transacción; también protege instancias desactualizadas. Las validaciones y Policies siguen siendo de aplicación, no restricciones físicas frente a SQL masivo.

Invocar como transacción autónoma; si el llamador ya tiene una transacción MariaDB, deberá haber establecido `READ COMMITTED` como aislamiento de sesión antes de iniciarla, sin un override por transacción. Se rechazan otros aislamientos externos para evitar instantáneas antiguas en las lecturas de autorización/periodos. No se modifica el aislamiento de la aplicación. Las excepciones revierten la operación; futuros consumidores no deben ignorarlas ni reemplazar estos métodos por `create/update` directos.

## MV-031 — catálogo global de categorías

`MaintenanceActivityCategory` es un catálogo global independiente de Servicios y Periodos. Su Resource Filament vive en `Configuración`/`Servicios` según la navegación existente, permite alta y edición a los roles autorizados y no registra acciones de borrado. Supervisor puede listar solo registros activos; Administrador y Jefe consultan también inactivos para conservar y reactivar histórico.

La Policy exige permisos específicos `maintenance.activity-category.*` y, para gestión, rol Administrador o Jefe. El modelo protege validación, normalización y eliminación histórica; la base agrega unicidad global de nombre. No se añade relación a programas ni actividades, ni se deriva una planificación compartida.

## MV-032 — catálogos jerárquicos de actividad

Los modelos `MaintenanceActivityConcept` y `MaintenanceActivitySuboption` forman la cadena `Category → Concept → Suboption` mediante FKs restrictivas. `MaintenanceUnit` es un catálogo independiente hasta que se apruebe cómo se selecciona la unidad en la planificación o ejecución. Cada catálogo tiene Resource Filament propio, sin borrado, con consulta activa para Supervisor y gestión completa para Administrador/Jefe.

Las Policies usan permisos separados por catálogo y verifican rol, permiso y estado activo de la cadena para consulta operativa. Los Resources filtran en servidor y sus acciones de activar/desactivar vuelven a autorizar mediante Policy. No se crean programas por Servicio ni relaciones con Periodos, inventarios o actividades ejecutadas.

## MV-032-A — extensión del concepto

`MaintenanceActivityConcept` mantiene la jerarquía existente y agrega una relación opcional `unit()` hacia `MaintenanceUnit`. El Resource carga categoría y unidad anticipadamente, muestra código, unidad y símbolo, y busca por código. El selector limita nuevas opciones a unidades activas, conserva la opción histórica inactiva durante edición y el modelo repite esa validación en servidor. La Policy y los permisos de MV-032 no cambian.

Pruebas funcionales: `MaintenancePeriodLifecycleTest` sobre SQLite en memoria, con el guard original intacto. Concurrencia: `MaintenancePeriodConcurrencyTest` sobre instancia MariaDB desechable, conexiones en procesos PHP separados y comprobación de esperas reales InnoDB; `MariaDbTestCase` valida socket/directorio/base/servidor sin red antes de migrar. No ejecuta pruebas sobre la conexión operativa; sin opt-in explícito, esos casos se omiten con motivo visible.

## MV-034 — planificación por Servicio — 2026-11-17

`MaintenanceService → MaintenanceWorkProgramItem` representa el programa general
sin encabezado adicional. `App\MaintenanceWorkProgram::save(actor, serviceId,
data, itemId?)` es la operación de escritura para Filament y futuros consumidores:
bloquea el Servicio, resuelve la partida dentro de ese propietario, comprueba
permisos con el usuario persistido, valida y guarda en una transacción. También
adquiere locks compartidos de Planta/Cliente. No modifica Periodos ni crea
actividades, movimientos, evidencias o reportes.

`WorkProgramItemsRelationManager` se registra en el Resource existente de Servicios,
en consulta y edición. Autoriza al propietario al montar y en posteriores
peticiones Livewire; las acciones vuelven a autorizar en servidor. No añade un
catálogo global ni rutas independientes. El orden se cambia mediante el campo
Orden de la partida, sin una vía de actualización masiva que omita validaciones.

La Policy exige `maintenance.program.view` y acceso a Servicio para consultar;
para escribir, además `maintenance.program.manage`, rol Administrador/Jefe y
Servicio Planeado o Activo y Cliente activo (excepción exclusiva de planificación
aprobada el 17-11-2026). El Supervisor solo consulta Servicios con
asignación vigente, incluso si recibe por error el permiso manage. Los nuevos
permisos se declaran en el seeder; no se han aplicado a la BD operativa.

El modelo valida cantidades, pertenencia de subopciones, unidades y ubicación,
y conserva etiquetas seleccionadas frente a renombres del catálogo. No se crea
versionado, aprobación ni ejecución anticipada. Las garantías de concurrencia
específicas de MariaDB requieren comprobación aislada; los tests SQLite no prueban
los locks InnoDB ni convierten la validación de aplicación en una restricción SQL.

## MV-036 — ciclo e historial del programa — 2026-11-23

Un encabezado uno a uno por Servicio conserva `draft`, `active` y `completed` sin
modificar el ciclo del Servicio. La activación guarda el snapshot inicial; los
cambios sustanciales activos crean eventos inmutables y revisión; orden/notas dejan
auditoría administrativa. No se crean actividades, inventario, Periodos o reportes.
## MV-037 — muestra documental del programa — 2026-11-23

`MaintenanceWorkProgramSamplePdf` prepara Servicio, Planta, Cliente, Programa,
partidas, ubicaciones y eventos con carga anticipada. El controlador vuelve a
autorizar `view` sobre el Servicio y exige `maintenance.program.view`; la descarga
no escribe estados, revisiones ni auditoría.

La presentación usa un layout Blade institucional común y una vista específica de
Programa. Separa encabezado, cuadrícula, barras de sección, tablas y pie para
reutilización posterior. `barryvdh/laravel-dompdf` transforma la vista a PDF carta
horizontal, sin almacenar documentos en GCS ni declarar un reporte oficial.

## MV-040 — persistencia de ejecución

La ejecución no reutiliza partidas de programa: una actividad operativa conserva su snapshot inicial y separa cada avance diario en maintenance_activity_progresses. La autorización, captura, transiciones y evidencias no forman parte de esta base de persistencia y se implementarán posteriormente.

## MV-041-R — separación de planificación y captura diaria

El Programa permanece como consulta de planificación; la captura diaria ocurre en el Servicio asignado y registra el trabajo realmente realizado. La futura acción única resolverá el Periodo por fecha, creará/reutilizará la actividad lógica sin agrupar trabajos distintos automáticamente y guardará el avance diario. No cambia la arquitectura física ni concede al Supervisor edición de partidas o revisiones.

## MV-041-S — interfaz operativa del Supervisor

La navegación operativa utiliza el Resource Filament de Servicios existente:
«Mis servicios» aplica el scope de asignación vigente; las Policies siguen siendo
la frontera de acceso de la página, acciones y peticiones Livewire. La lectura
histórica no se restringe por estado de Servicio/Cliente, pero `operate()` sí los
exige para cualquier captura nueva. El mismo `ActivitiesRelationManager` abre
la captura y consulta el historial, mientras que `WorkProgramItemsRelationManager`
permanece de sólo lectura para Supervisor. La escritura se delega sin duplicación a
`MaintenanceActivityCapture`, por lo que conserva su transacción, bloqueos,
autorización y creación de actividad, avance y evento.

## MV-041-P — panel operativo independiente del Supervisor

El panel Filament `supervisor`, en `/supervisor`, es la interfaz operativa móvil
del rol Supervisor. `User::canAccessPanel()` separa el acceso: Administrador y
Jefe de supervisores usan exclusivamente `/admin`; Supervisor usa exclusivamente
`/supervisor`. No hay otro guard, usuario, permiso ni modelo.

El panel muestra «Mi jornada», Servicios activos asignados y un historial de
Servicios autorizado. El Resource específico reutiliza `visibleTo()`, las
Policies, `ActivitiesRelationManager`, `WorkProgramItemsRelationManager` y
`MaintenanceActivityCapture`; no duplica consultas ni lógica de captura. La
consulta histórica mantiene las reglas de visibilidad vigentes y la captura sólo
se ofrece cuando `operate()` la autoriza. Las actividades se apilan como tarjetas
en móvil y conservan la tabla en escritorio.

## MV-003-A — administración operativa de usuarios

El panel administrativo `/admin` permanece para Administrador y Jefe de
supervisores. `UserResource` es visible y accesible sólo al
rol `Administrador`, mediante `UserPolicy`; crea y edita cuentas con exactamente
un rol Spatie permitido (Administrador, Jefe de supervisores o Supervisor), sin
editor de permisos individuales. La contraseña inicial se captura una sola vez,
se valida y persiste mediante el cast `hashed`; no se muestra después.

No se agregó estado de cuenta ni eliminación de usuarios: no existe columna de
estado en el esquema y una bandera visual no bloquearía sesiones de forma segura.
El recurso tampoco ofrece borrado y protege que el último Administrador no sea
degradado. Las asignaciones se administran en la vista o edición de un Servicio,
en «Supervisores asignados», con supervisor existente, vigencia y finalización
histórica (`active=false` o fecha final); el modelo conserva sus validaciones y
prohíbe eliminarlas.

## MV-069 — ajustes autorizados de inventario

`InventoryAdjustmentRegistration` registra `adjustment_in` y `adjustment_out`
únicamente sobre el saldo existente de Servicio/Material. Revalida que el actor
sea Administrador o Jefe de supervisores con `maintenance.inventory.adjust`, que
el Servicio, Planta y Cliente estén activos, que el material esté activo,
que el inventario inicial esté aplicado y que la fecha pertenezca a
un Periodo abierto existente. En la misma transacción, con el bloqueo por Servicio
de MV-067, calcula el saldo con `BigDecimal`, crea un movimiento inmutable con
responsable, fecha, Periodo y motivo, y actualiza el saldo; no asocia actividad ni
modifica otros Servicios. La sección de ajustes es un Relation Manager de sólo
lectura con acción de cabecera en el detalle del Servicio; Supervisor conserva
sólo la consulta si los permisos existentes la permiten.

## MV-070 — sustitución con recobro opcional

`ActivitiesRelationManager` conserva «Materiales utilizados» y añade «Materiales
recuperados» en el alta diaria y en cada avance. `MaintenanceActivityCapture`
coordina ambas listas dentro de la transacción existente y ordena operaciones
por `material_id`; delega consumos en `InventoryExitRegistration` y recobros en
`InventoryEntryRegistration`. Este último acepta una referencia opcional a
actividad, sin alterar las entradas generales MV-065. El recobro usa movimiento
`entry` y conserva actividad, fecha, Periodo, actor y observaciones; incrementa
únicamente el saldo de ese Servicio/material R. El historial previo se muestra
como lectura y nunca se vuelve a enviar.

N/R siguen siendo materiales independientes. Se permite un material R activo
del catálogo global sin habilitación previa en la Planta. El inventario inicial
aprobado debe estar completamente aplicado.
Si un recobro R ligado a una actividad no tiene saldo del Servicio, su primer
movimiento crea el saldo operativo en `0.000` dentro de la misma transacción y
lo incrementa con `BigDecimal`; los siguientes recobros reutilizan esa fila.
Esto no crea un movimiento `initial` ni altera el levantamiento aprobado. Las
entradas generales MV-065 también pueden crear el primer saldo en cero, después
de comprobar la aplicación completa del inventario inicial.

### MV-071 — instalación de material faltante

La instalación usa las acciones de captura diaria y avance existentes: el
Supervisor selecciona un concepto del catálogo, registra la ejecución, añade los
materiales en «Materiales utilizados» y deja «Materiales recuperados» vacío.
`MaintenanceActivityCapture` genera salidas mediante
`InventoryExitRegistration`; no se crea entrada ni se pide un tipo adicional de
movimiento. Puede consumirse N o R existente, con autorización y saldo suficiente.
La sustitución MV-070 puede añadir recobro R explícito; recepción MV-065 y ajuste
MV-069 permanecen operaciones separadas. No hay detección automática ni catálogo
especial de faltantes.

### MV-072 — materiales globales activos en operaciones

Las entradas, consumos, recobros y ajustes aceptan materiales activos del
catálogo global sin exigir `plant_materials.is_enabled`. Las entradas generales
pueden crear el saldo Servicio/Material en `0.000` únicamente tras validar la
materialización completa del inventario inicial; nunca generan otro movimiento
`initial`. Recobros siguen restringidos a materiales R y pueden crear su primer
saldo. Consumos y ajustes requieren el saldo existente; consumos también exigen
cantidad disponible. Permisos, Periodo abierto, Servicio/Planta/Cliente activos,
asignación del Supervisor, transacciones, bloqueos y trazabilidad no cambian.
`plant_materials` y la habilitación histórica se conservan para administración y
posibles restricciones futuras.

### MV-073 — diseño del inventario por Periodo — 2026-12-18

El inventario del corte se diseña como un snapshot canónico 1:1 con
`MaintenancePeriod`, con líneas únicas por Material. No se copia saldo entre
Servicios: el Servicio es parte de la identidad del Periodo y sus materiales se
obtienen de las líneas del snapshot anterior y de los movimientos asociados al
Periodo actual. `ServiceMaterialBalance` sigue siendo el saldo operativo actual,
no una fuente para reconstruir cortes históricos.

Para el primer Periodo, `initial` origina la apertura y nunca suma a Entradas.
En los siguientes, la apertura es el final inmutable del snapshot inmediatamente
anterior del mismo Servicio. Materiales nuevos comienzan en `0.000`; los
materiales que ya tenían línea se conservan aunque no tengan movimientos, y los
que tuvieron movimientos durante el corte se conservan incluso si terminan en
cero. `entry`, `exit`, `adjustment_in` y `adjustment_out` se agregan por Material
y FK explícita al Periodo.

El resultado usa `BigDecimal` y cantidades exactas a tres decimales:
`final = initial + entries - exits + adjustment_in - adjustment_out`. Los
ajustes positivos y negativos se congelan por separado y su neto se deriva. Los
movimientos se seleccionan por `maintenance_period_id`, verificando que su
`occurred_at` sea coherente con el rango del Periodo y no posterior al instante
de corte. `created_at` no reemplaza la fecha efectiva. Los límites de fecha son
inclusivos por día; los Periodos consecutivos deben seguir siendo adyacentes.

En `open`, `MaintenancePeriodInventoryConsolidation::calculate()` ofrece un
cálculo provisional de lectura hasta su instante de cálculo. La operación
`materialize()` persiste atómicamente un único snapshot para un Periodo
`approved`, con actor y fecha; rechaza Periodos futuros y movimientos válidos
posteriores al instante guardado como `materialized_at`. No crea movimientos ni
actualiza el saldo operativo. Servicio y Periodo se bloquean en el orden usado
por las operaciones de inventario; se exige la cadena anterior y el cierre
exige snapshot si hay movimientos del Periodo actual o continúa un corte ya
materializado. Historial de movimientos del Servicio sin una cadena materializada
no bloquea por sí solo un Periodo vacío. Cabecera y líneas son inmutables
mediante el dominio Eloquent. La integración futura corresponde a la transacción
de aprobación: después de bloquear Servicio/Periodo y validar autorización y
estado, invocar `materialize()` antes de confirmar la transición a `approved`.
Esa transición todavía no existe, por lo que no se agrega un bloqueo anticipado
ni una interfaz; véase `docs/decisiones-tecnicas.md`.

## MV-076 — consulta operativa por Servicio — 2026-12-22

El detalle del Servicio presenta `service_material_balances` y movimientos con
Relation Managers de sólo lectura. Las existencias representan el saldo actual;
no se confunden con los snapshots inmutables por Periodo de MV-074. Las consultas
se limitan a las relaciones del Servicio autorizado, reutilizan el permiso
`maintenance.inventory.view` y cargan anticipadamente material, unidad, Periodo
y responsable.

## MV-080 — arquitectura del reporte por Periodo aprobada como diseño

**Diseño aprobado documentalmente; no implementado.** El Periodo es la identidad
y fuente única de aprobación; una cabecera documental 1:1 almacenará folio, selección y
referencia al PDF oficial. Las operaciones y evidencias existentes siguen siendo
la fuente del historial interno. El PDF contiene únicamente avances y hallazgos
seleccionados con sus fotografías elegidas, pero el inventario comprende todos
los movimientos válidos y consume el snapshot canónico MV-074. La propuesta de
datos y sus límites están en [modelo de datos](modelo-datos.md#mv-080--reporte-único-por-periodo-diseño-aprobado-no-implementado).

Flujo previsto: Supervisor captura y envía `open → submitted`; Jefe revisa y
selecciona, puede solicitar `changes_requested` con motivo; Supervisor corrige y
reenvía al mismo corte; Jefe aprueba y después se consulta o descarga el PDF
oficial. `closed` permanece como cierre posterior existente. Estos estados ya
están definidos, pero envío, devolución, reenvío y aprobación aún no existen.
La aprobación del Periodo es la única aprobación del Reporte; una vez aprobado,
no regresa a captura ordinaria ni se implementan reaperturas, versiones o edición
del PDF aprobado. Las devoluciones previas reutilizan el mismo Periodo. No se
crea una aprobación paralela ni se modifica el inventario operativo.
Las capturas actuales exigen `open`; por ello, para corregir tras una devolución
habrá que definir si la transición regresa a `open` o si ciertas correcciones se
permiten en `changes_requested`. No se presume ninguna opción aprobada ni que los
formularios actuales permitan corregir todos los datos históricos.

La aprobación futura debe bloquear Servicio y Periodo, reautorizar y verificar
estado, selección, consistencia temporal y concurrencia. Dentro de una misma
transacción DB debe establecer `approved`, llamar a `materialize()` —que hoy
exige ese estado— y asociar los metadatos del documento sin recalcular snapshots
existentes; si falla, revierte todo. El código actual de captura no demuestra que
todos los escritores participen en el mismo bloqueo del Servicio ni que un corte
en revisión quede congelado: MV-081/MV-082 deben cerrar esa carrera antes de
declarar una aprobación consistente. `calculate()` sólo admite `open`, por lo
que también deben resolver la vista provisional durante revisión.

Almacenamiento externo y transacción SQL no comparten commit: propuesta para
MV-089 y posteriores es generar un candidato privado bajo ruta única, confirmar
que existe y verificar bajo bloqueo que sigue correspondiendo al contenido y
selección que se aprueban. Si cambió algo, rechazar y regenerar. Sólo entonces
confirmar referencia/huella, estado y snapshot en DB; ante fallo, retirar el
candidato de forma segura o dejarlo identificado para limpieza controlada. No
sobrescribir el archivo aprobado; una falla de almacenamiento debe impedir la
aprobación oficial. La implementación deberá probar caídas, reintentos y
descargas autorizadas sin asumir atomicidad entre DB y Filesystem.

Para Servicios con `report_frequency = none` se conservan Periodos operativos,
actividades, hallazgos, movimientos e inventario, sin exigir PDF ni revisión
editorial periódica. El cierre operativo mínimo y su integración con el snapshot
MV-074 siguen sin diseñar: no suponen saltarse continuidad ni integridad, ni
modifican el comportamiento actual de `close()` o `materialize()`.

El formato oficial de reporte no se encontró en los archivos accesibles del
proyecto: la documentación funcional describe portada, croquis, actividades,
fotos, hallazgos e inventario, pero no acredita la maqueta real. El PDF previo de
Programa es otra salida y no es el reporte oficial. Deben confirmarse formato,
disponibilidad y autorización de croquis antes de comprometer la plantilla.

### MV-081 — alcance previsto, pendiente de implementación

El Supervisor autorizado enviará `open → submitted` mediante una transacción que
vuelva a leer y bloquear Servicio/Periodo, revalide actor, asignación, permiso y
estado persistido, y rechace envíos repetidos. Tras el envío no se admitirán
capturas ni movimientos ordinarios asociados a ese Periodo; la protección será
de servidor, no sólo visibilidad de botones. Se conservan los registros fuente.
Se reutilizarán permisos y estructuras existentes si son suficientes; cualquier
permiso o tabla adicional debe justificarse antes de implementarse. MV-081 no
incluye devolución, selección editorial, aprobación ni PDF.

La revisión de puntos de escritura deberá comprender, como mínimo, creación y
avance de actividades y apertura por fecha (`MaintenanceActivityCapture` y
`MaintenancePeriodLifecycle`), evidencias de actividad, captura y atención de
hallazgos y sus evidencias, materialización inicial, entradas, salidas/consumos,
recobros y ajustes. Deben verificarse tanto los controles actuales de `open` como
la serialización con el envío: una comprobación previa sin bloqueo compatible
no demuestra que una escritura concurrente quede fuera del corte enviado. La
atención posterior de un hallazgo conserva su Periodo original y debe evaluarse
por el Periodo operativo de atención, no bloquearse simplemente por el estado del
Periodo de detección. Ninguna de estas adaptaciones se implementa en MV-080.

### MV-081 — envío del Periodo

La acción del detalle del Servicio utiliza `MaintenancePeriodLifecycle::submit`:
bloquea Servicio y Periodo, reautoriza el permiso existente y registra actor e
instante al pasar de `open` a `submitted`. Las escrituras ordinarias comprueban
el Periodo abierto bajo el bloqueo del Servicio; la atención posterior de un
hallazgo utiliza el Periodo abierto de atención. Enviar no materializa inventario
ni aprueba el corte. MV-082 conserva pendiente la integración de aprobación y
materialización definitiva. La garantía de espera entre transacciones requiere
validación adicional en InnoDB aislado.

### MV-030 — apertura asistida desde el Servicio

El detalle administrativo consulta una propuesta sin escritura y presenta el
rango para confirmación. `MaintenancePeriodLifecycle::open()` sigue siendo la
única frontera de apertura manual: revalida rol, permiso, estado, fechas y
propuesta bajo el bloqueo del Servicio. Para `none` recibe fechas manuales.
Las fechas persistidas no son editables mediante el modelo. No se añade creación
al iniciar el Servicio ni al enviar un Periodo; se conserva la apertura ya
existente de MV-030-A durante la captura de actividades.

### Consulta del inventario por Periodo

El detalle del Servicio ofrece una consulta de solo lectura a usuarios con
`maintenance.inventory.view` y acceso autorizado al Servicio. Para Periodos
abiertos utiliza `MaintenancePeriodInventoryConsolidation::calculate()`; el
resultado es provisional y puede cambiar. Para Periodos aprobados o cerrados
solo presenta un snapshot definitivo ya existente. No reconstruye cortes ni
utiliza los saldos actuales como histórico; si falta un corte anterior comunica
el bloqueo de continuidad. La consulta no modifica el envío MV-081 ni
materializa MV-074. La aprobación de Periodos continúa pendiente.
