# Decisiones, aclaraciones y preguntas abiertas

## Aprobadas como aclaraciones operativas posteriores (confirmadas en conversación del proyecto)
| Fecha | Tema | Decisión |
|---|---|---|
| 2026-10-26 | MV-006 Client y Plant | Ambos `short_name` opcionales (`nullable`), confirmados expresamente por el responsable |
| 2026-10-26 | MV-006 Plant | nombre único dentro del cliente, no global |
| 2026-10-26 | Desactivar cliente | conservar plantas e histórico; impedir nuevas operaciones; sin cascada |

Responsable: usuario responsable del proyecto. Referencia: autorización explícita de integración documental del 2026-10-26, puntos 4 y 5. Estatus: aprobado. Impacto futuro: ambos campos admiten NULL en migraciones, modelos, validación e interfaces; probar ambos casos. Esta integración solo registra el acuerdo, no cambia el esquema ni implementa funcionalidades.

Vínculos: [instrucciones](../AGENTS.md), [reglas de dominio](../.ai/rules/kpgroup-domain.md), [modelo](modelo-datos.md) y [plan](../PLANS.md).

## Establecidas en documentos fuente
- Core neutral y reutilizable para futura inspección, sin implementar inspección ahora.
- Track y TrackSwitch hermanos bajo Plant; TrackSection hijo de Track.
- Servicio-supervisor muchos a muchos temporal y simultáneo.
- Esteban aprueba reportes, autoriza materiales; permisos Spatie reforzados con políticas.
- Evidencias GCS en producción mediante Filesystem; DB solo metadatos.

## Pendientes fuente P-01 a P-06
| ID | Tema | Estado |
|---|---|---|
| P-01 | Subopciones de mantenimiento general | No definido |
| P-02 | Escala criticidad | No definido |
| P-03 | Límite exacto de fotos seleccionadas para PDF | No definido |
| P-04 | Formato definitivo folio | No definido; sugerencia `RMT-AAAA-######` NO aprobada |
| P-05 | Planta piloto/datos reales/croquis | No recibido |
| P-06 | Inventario inicial/materiales piloto | No recibido |

## Preguntas de implementación abiertas (NO decisiones aprobadas)
- Collation/caso/espacios y unicidad `plants.name` por cliente.
- Con `Client.active=false`, el bloqueo de nuevas operaciones y la conservación/lectura autorizada del histórico están aprobados. La creación de nuevas plantas está expresamente incluida en el bloqueo por la solicitud MV-006…MV-008. Falta clasificar por módulo las altas de servicios, periodos, actividades, hallazgos y movimientos; definir tratamiento de correcciones de registros existentes, cambios de cliente de una planta, reactivaciones y cierre/revisión/aprobación de reportes ya iniciados. No presumir excepciones ni ejecutar acciones afectadas sin resolver su clasificación. La opcionalidad de ambos `short_name` ya está resuelta.
- Límite físico de 6 evidencias por actividad mencionado en reuniones previas frente al documento que indica múltiples fotos: **verificar aprobación formal antes de imponer límite**.
- Diferencias `location_type=either/none` frente a RN-004.

Toda nueva decisión: fecha, responsable, referencia, efecto en base de datos/UI/pruebas y estatus de aprobación. No cambiar normas silenciosamente.

## MV-006…MV-008 — implementación autorizada el 2026-10-26

Responsable funcional: usuario responsable del proyecto. Referencia: solicitud
adjunta «KP Group — Implementación MV-006 a MV-008», secciones 3–6.

- Confirmado: bloquear el alta de nuevas plantas para clientes inactivos en esta
  fase. Las demás operaciones se concretarán en sus módulos.
- Campos, longitudes, nullability, active=true, timestamps, FK obligatoria con
  restricción de eliminación y UNIQUE(client_id, name) se implementan exactamente
  como solicitados. Sin columnas adicionales ni SoftDeletes.
- Decisión técnica: validación en Plant::booted(), mediante el callback creating
  de Eloquent y ValidationException en client_id. Justificación: centralizar el
  rechazo en create/save/relaciones y el futuro flujo Eloquent de Filament, sin
  crear observers, clases de eventos ni una capa de servicios. La consulta usa
  la relación como query; no confía en una instancia de Client cargada previamente.
- La FK comprueba existencia y preserva clientes con plantas; el índice comprueba
  unicidad. El estado activo del cliente se valida en aplicación, no mediante FK.
- Sin normalización adicional ni colación impuesta por estas migraciones; se
  hereda la configuración de la conexión. La equivalencia de mayúsculas, acentos
  y espacios necesita validación en MariaDB de testing antes del despliegue.
- Límites: insert/upsert/SQL directo y escrituras con eventos deshabilitados no
  ejecutan creating. Una desactivación concurrente entre comprobación e INSERT
  requiere coordinación transaccional futura; no se afirma garantía atómica.
  Los futuros escritores deben respetar este punto de entrada y revisar concurrencia.
- No se implementan reglas nuevas para edición/reasignación de plantas existentes,
  reactivación ni otras operaciones todavía pendientes. Tampoco autorización HTTP:
  conservar lectura Eloquent del histórico no equivale a una Policy implementada.

Pruebas, limitaciones del motor y comandos: [estado del proyecto](estado-proyecto.md).

## MV-003 y permisos MV-009/MV-010 — 2026-10-27

Referencia: solicitud del responsable «KP Group — Desarrollo MV-003, MV-009 y
MV-010», secciones 3 y 6; documentación v1.1, secciones 2.2 y 9.

Implementado dentro de la autorización de MV-003: User implementa FilamentUser.
canAccessPanel() permite exclusivamente el panel admin a Administrador, Jefe de
supervisores o Supervisor, con el guard del panel. La lista de roles procede de
la solicitud expresa y no depende de APP_ENV. No se inventa un permiso de panel
ni se concede administración de catálogos mediante maintenance.core.view.

### Permisos aprobados e implementados

Inspección: existen 25 permisos web, coincidentes con RolePermissionSeeder.
Administrador y Jefe tienen 25 cada uno; Supervisor tiene 15. No existen permisos
específicos de consulta/gestión de clientes o plantas. maintenance.plant-material.manage
corresponde a inventario de materiales de planta, no a administrar plantas.

Ampliación mínima aprobada, siguiendo el patrón view/manage existente:

| Permiso nuevo | Uso propuesto en Policy | Administrador | Jefe de supervisores | Supervisor |
|---|---|---|---|---|
| maintenance.client.view | ClientPolicy viewAny/view, listado e histórico | Sí | Sí | No |
| maintenance.client.manage | ClientPolicy create/update, incluido active | Sí | Sí | No |
| maintenance.plant.view | PlantPolicy viewAny/view, listado e histórico | Sí | Sí | No |
| maintenance.plant.manage | PlantPolicy create/update, incluido active | Sí | Sí | No |

- Todas las altas/ediciones requerirían acceso al Resource y su permiso de gestión;
  comprobación mediante Gate/Policies y controles de Filament en servidor, también
  para URL directa y peticiones Livewire. La navegación no será el control de acceso.
- No se proponen permisos de eliminación ni acciones de borrado; delete/deleteAny
  se denegarían. La baja se realizaría con active.
- Supervisor conserva acceso al panel, pero no recibe consulta global de estos
  catálogos. Su futura consulta por asignaciones sigue pendiente de ese módulo.
- Alternativa si se requiere separar altas de modificaciones: seis permisos,
  view/create/update por catálogo; active quedaría bajo update. No es necesaria
  para la matriz actual, que concede conjuntamente ambas operaciones.
- El seeder fue ampliado y la matriz se probó en SQLite aislada. Ejecutarlo sobre
  MariaDB de desarrollo es una escritura de datos separada y aún no realizada;
  antes de hacerlo, revisar que syncPermissions no retire permisos ajenos añadidos
  entretanto.
- Continúan pendientes las reglas para reasignar plantas y corregir/reactivar bajo
  clientes inactivos. La autorización de permisos no resuelve esas decisiones.

La autorización posterior permitió modificar el seeder y los permisos se verificaron
en aislamiento. Los Resources y Policies se implementaron según esta matriz; su
validación MariaDB y cualquier alcance por asignaciones futuras permanecen pendientes.

## Ajustes finales MV-009/MV-010 — 2026-10-27

Referencia: solicitud «KP Group — Ajustes finales MV-009 y MV-010».

- El selector de cliente de PlantResource limita las opciones activas durante la
  creación. En edición conserva como opción el cliente actual aunque esté inactivo,
  para no romper la consulta histórica.
- PlantResource muestra un aviso informativo cuando la planta pertenece a un cliente
  inactivo. El aviso no bloquea guardar ni introduce un flujo de auditoría.
- La localización de la aplicación quedó en `es`, con fallback `es` y Faker
  `es_MX`. Filament usa sus traducciones nativas; no se modificó `vendor` ni se
  instalaron paquetes.
- Se mantienen las validaciones existentes: alta y reasignación hacia clientes
  inactivos se rechazan; desactivar un cliente no altera sus plantas; no existe
  eliminación física.

## MV-011/MV-012 — vías y cambios — 2026-10-29

Referencia: solicitud adjunta «KP GROUP — SEMANA 02 — MV-011 y MV-012», secciones
2–7; documentación funcional v1.1, secciones 3, 4, 6–9. Responsable: usuario
responsable del proyecto.

- Se implementan vías y cambios como catálogos independientes, ambos vinculados
  directamente a Plant. `TrackSwitch` no pertenece a Track ni tiene tramos.
- Se aplican exactamente los campos y longitudes indicados por la solicitud. La
  aclaración aprobada el 2026-10-29 añade `UNIQUE(plant_id, name)` para Track y
  `UNIQUE(plant_id, code)` para TrackSwitch. Esta aclaración sustituye la decisión
  inicial de Semana 02 que omitía índices únicos por falta de regla definida.
- Las FKs a `plants.id` usan `RESTRICT`; así se conserva la jerarquía histórica y
  no hay borrados en cascada. Los registros se desactivan mediante `active`; no se
  agregan SoftDeletes. El futuro TrackSection deberá preservar esta integridad.
- Las altas Eloquent de Track y TrackSwitch comprueban cliente y planta activos
  con `creating`/`ValidationException`, conforme a la aclaración aprobada. Una
  desactivación no modifica el estado ni el código de los registros relacionados.
- No se editaron migraciones de clientes/plantas, roles, permisos, Gantt ni
  archivos de croquis; `sketch_disk` y `sketch_path` son metadatos únicamente.

## MV-013/MV-014 — tramos — diseño inicial sustituido 2026-11-02

Referencia: solicitud adjunta «KP GROUP — SEMANA 02», apartados 2, 4–9; secciones
3, 4, 6–9 de la documentación funcional v1.1. Responsable: usuario responsable
del proyecto. Se incorporan las decisiones expresas sobre unicidad e inactividad.

- `UNIQUE(track_id, name)` para tramos; mismo nombre en distintas vías permitido.
  El nombre es manual y se guarda exactamente como se ingresa. No se deriva ni se
  valida contra códigos de delimitadores.
- Diseño inicial: referencias opcionales de inicio/fin a TrackSwitch. Esta decisión
  queda sustituida por la aclaración funcional del responsable registrada abajo.
- Solo al crear un tramo se exige que su Cliente, Planta y Vía estén activos. Al
  desactivar cualquiera de esos catálogos no se alteran los tramos existentes ni
  se bloquean sus ediciones generales. Track y TrackSwitch también rechazan altas
  bajo cliente o planta inactivos. No se añaden Policies, permisos ni UI.
- Las migraciones de Track y TrackSwitch no aparecen en el historial MariaDB y
  sus tablas no existen allí; se actualizaron in place con los índices únicos.
  Validar colación/caso/acentos y restricciones sobre MariaDB antes de aplicar.
- Como los estados y delimitadores se verifican en eventos Eloquent, SQL directo,
  `insert`/`upsert` y escrituras silenciosas pueden omitir esas reglas. No se
  declara garantía frente a concurrencia entre desactivación y alta.

## Aclaración funcional MV-013/MV-014 — 2026-11-02

Responsable: usuario responsable del proyecto. Esta aclaración sustituye las
referencias de inicio/fin del diseño inicial. TrackSection pertenece únicamente a
Track. `name` es texto operativo manual (por ejemplo `C1-C2`, `C1-V2` o
`C4-Patio`); no se parsea ni se asocia con TrackSwitch, vías nombradas o lugares
en los extremos. Se conservan `UNIQUE(track_id, name)`, `code` nullable, `active`,
timestamps y la FK restrictiva a Track.

La migración correctiva
`2026_11_02_200932_remove_switch_references_from_track_sections_table.php`
elimina las columnas/FKs y los índices individuales de las referencias, sin
recrear la tabla. Falla antes del cambio si encuentra alguna referencia no nula.
La inspección de MariaDB por lectura confirmó cero tramos y cero referencias no
nulas; las filas y atributos restantes se preservan. Su `down()` recrea columnas
nullable vacías y FKs, pero no puede recuperar valores anteriores. No se ejecuta
rollback como parte de esta corrección.

## MV-015/MV-016 — mantenimiento de Vías y Cambios — 2026-11-02

Responsable: usuario responsable del proyecto. Se aprueban los Resources de Track
y TrackSwitch dentro de `Configuración`, con lectura/gestión exclusiva para
Administrador y Jefe de supervisores. Supervisor no recibe acceso global. Se
agregan únicamente `maintenance.track.view`, `maintenance.track.manage`,
`maintenance.track-switch.view` y `maintenance.track-switch.manage`; no se crean
permisos de borrado. Las Policies deniegan delete/deleteAny/restore/forceDelete.

Las altas requieren una Planta y Cliente activos. En edición, el selector mantiene
la Planta histórica actual; se permite guardar correcciones conservando esa
relación, pero no reasignar a otra Planta inactiva ni a una Planta cuyo Cliente
esté inactivo. Las vías se validan únicas por `(plant_id, name)` y los cambios por
`(plant_id, code)`, con mensajes locales y sus índices como garantía de base de
datos. No hay unicidad de `Track.code`. La baja es lógica y no cascada. Croquis no
se expone ni se administra todavía. TrackSwitch no se relaciona con TrackSection.

La actualización de `RolePermissionSeeder` es idempotente, pero `syncPermissions`
asigna exactamente la lista definida a Administrador y Jefe y reemplaza cualquier
permiso adicional que se les hubiera concedido fuera del seeder. La lectura de
MariaDB observó actualmente 29 permisos en cada uno y 15 en Supervisor, sin los
cuatro permisos nuevos; no ejecutar el seeder allí sin autorización de escritura.

## MV-017 — administración de Tramos desde Vía — 2026-11-02

Responsable: usuario responsable del proyecto. TrackSection se administra con
Relation Manager nativo `sections` dentro de la edición de Track. No se crea un
Resource global ni se modifica el esquema. El `track_id` lo asigna la relación
propietaria; no aparece en el formulario y el modelo rechaza cambiar el propietario
después de crear el tramo. La tabla consulta exclusivamente los tramos de esa Vía.

`TrackSectionPolicy` reutiliza `maintenance.track.view` y
`maintenance.track.manage`; no se añaden permisos. `canViewForRecord()` comprueba
de nuevo el tipo/existencia de la Vía y la autorización sobre el propietario en
la página de edición de Track. No hay acciones de borrado. Las altas siguen
bloqueadas cuando Cliente, Planta o Vía están inactivos. Registros históricos
existentes siguen visibles y editables; la edición no comprueba estados para
bloquear correcciones.

## Ajustes de interfaces MV-015/MV-017 — 2026-11-03

Responsable: usuario responsable del proyecto. Referencia: solicitud adjunta
«KP GROUP — Ajustes de interfaces MV-015 y MV-017», apartados 2–8. Se conserva
`SectionsRelationManager` y se agrega el Resource independiente `TrackSection`,
ambos con `TrackSectionPolicy` y permisos existentes `maintenance.track.view` /
`maintenance.track.manage`. Administrador y Jefe de supervisores pueden consultar
y administrar; Supervisor no accede al catálogo global. No hay eliminación física.

En el catálogo se selecciona una Vía activa bajo Planta y Cliente activos; el
selector identifica Cliente, Planta y Vía. La propietaria queda deshabilitada en
edición y el modelo continúa rechazando cualquier cambio de `track_id`. Se permite
corregir tramos históricos vinculados con infraestructura inactiva. La tabla
global ofrece búsqueda, filtros por Planta/Vía/estado y activación lógica. No se
cambia el esquema de `track_sections` ni se agrega relación con TrackSwitch.

El responsable aprobó además `UNIQUE(plant_id, code)` en `tracks`, conservando
`UNIQUE(plant_id, name)`. `code` permanece nullable: códigos no nulos pueden
repetirse entre Plantas, pero no dentro de una misma Planta; varios NULL por
Planta son válidos. El formulario valida la combinación al crear y editar, con
mensaje en español e ignorando la fila actual. No se generan ni modifican códigos
automáticamente. La migración aditiva
`2026_11_03_163105_add_plant_code_unique_to_tracks_table.php` añade o retira solo
el índice, sin recrear la tabla. La consulta MariaDB de solo lectura no encontró
grupos duplicados no nulos (`[]`); no se alteraron datos ni se aplicó la migración.

## Corrección MV-017 — códigos únicos por Vía — 2026-11-03

Responsable: usuario responsable del proyecto. Referencia: solicitud adjunta
«KP GROUP — Corrección MV-017 — Validación de códigos únicos por Vía en Tramos».
`TrackSection.code` sigue siendo opcional, pero los valores no nulos se validan y
se restringen como únicos dentro de `track_id`; otra Vía puede reutilizar el
código y una misma Vía puede tener múltiples NULL. La regla aplica en alta y
edición de `TrackSectionResource` y `SectionsRelationManager`, ignorando el
registro editado. El Relation Manager usa siempre el `track_id` del propietario.
No se cambia el modelo funcional ni se generan o modifican códigos.

Se agrega la migración incremental
`2026_11_03_180740_add_track_code_unique_to_track_sections_table.php`, con
`UNIQUE(track_id, code)`. Antes del índice, consulta códigos no nulos duplicados;
si encuentra alguno, aborta con vía, código, total e IDs para corrección manual.
`down()` elimina solo este índice. No reconstruye `track_sections` ni elimina
`UNIQUE(track_id, name)`.

Consulta de solo lectura MariaDB previa a la migración: `track_id=1`, `code=t1`,
`total=3`, IDs `1, 3, 4`. La migración no se ha aplicado y los registros no se
modificaron; aplicación pendiente de corrección manual y nueva revisión de datos.

## MV-018 — croquis y almacenamiento externo — pendiente al 2026-11-04

Responsable: empresa. Google Cloud Storage sigue sin método de facturación proporcionado o autorizado. No se elige proveedor alterno ni se implementa carga, consulta o reemplazo de croquis hasta contar con esa decisión corporativa.

## MV-018 — croquis técnicos privados en GCS — 2026-11-17

Referencia: solicitud explícita MV-018 del responsable del proyecto, 2026-11-17.
Responsable: usuario responsable del proyecto. Esta decisión posterior confirma la
integración GCS y sustituye el bloqueo corporativo registrado el 2026-11-04, que
se conserva como historial.

- El disco se selecciona con `MAINTENANCE_IMAGE_DISK` y no cambia el disco global
  de Laravel. Cada croquis se guarda privado con ruta generada por el servidor:
  `mantenimiento-vias/croquis/vias/{track_id}/{uuid}.{extension}`. MariaDB solo
  registra `tracks.sketch_disk` y `tracks.sketch_path`; no hay migración ni blob.
- Se aceptan JPEG, PNG y WebP de hasta 10 MB por defecto, con límite de píxeles
  configurable. Se valida contenido real mediante `finfo` y `getimagesize`,
  extensión coherente, archivo no vacío e integridad. GD está disponible e
  Imagick no; por decisión expresa el archivo aprobado se conserva idéntico, sin
  redimensionar, corregir orientación, recomprimir ni convertir color/transparencia.
- Un reemplazo primero guarda el nuevo objeto y después actualiza la referencia
  de la vía bajo transacción y bloqueo. Si falla esa actualización se intenta
  borrar solo el objeto nuevo sin referencia. El objeto previo no se borra: la
  retención y limpieza de versiones históricas quedan pendientes de una política
  aprobada.
- La consulta privada usa una ruta autenticada que vuelve a evaluar
  `TrackPolicy::view` y transmite el objeto por stream. No persiste ni expone
  URLs públicas o firmadas. La Policy actual permite Administrador y Jefe de
  supervisores; un Supervisor solo podrá consultar si una regla posterior le
  concede `view` sobre esa vía, sin que MV-018 altere permisos existentes.

## MV-019/MV-020 — validación y demostración — 2026-11-04

Responsable: usuario responsable del proyecto. La revisión integral confirmó que los catálogos de Clientes, Plantas, Vías, Cambios y Tramos se pueden demostrar sin MV-018. La demostración debe excluir croquis y nube, y usar SQLite `:memory:` o un entorno aislado autorizado, nunca seeders o datos de demostración en MariaDB de desarrollo.

La inspección MariaDB posterior halló que ya no existen grupos duplicados no nulos de `track_sections.code`. Se conserva el registro histórico de la consulta previa de tres duplicados; no se infiere cómo fueron regularizados y esta revisión no modificó datos. La migración `2026_11_03_180740_add_track_code_unique_to_track_sections_table.php` sigue sin registrarse ni aplicarse, por lo que aún falta la garantía física `UNIQUE(track_id, code)` en MariaDB. Su aplicación requiere autorización separada, confirmación del destino y revisión previa de duplicados.


## MV-021 — acuerdos y propuestas del modelo — 2026-11-04

Referencia: solicitud adjunta «KP GROUP — SEMANA 03 — MV-021», apartados 2–9;
documentación v1.1 §7 (p. 12), §8–9 y §13; reglas originales RN-001…003,
RN-026 y RC-002/003/029/032…035. Responsable funcional y de aprobación: usuario
responsable del proyecto. Autor de las propuestas técnicas: Codex. Fecha de este
registro: 2026-11-04. Autorizar el análisis no equivale a aprobar estas propuestas
ni a autorizar MV-022. Se conserva el historial anterior.

### Confirmado por las fuentes y la solicitud

- Servicio pertenece a una Planta. Nueve atributos y valores de frecuencia/estado
  contrastados en la tabla de v1.1; pedido, fin y notas opcionales.
- Asignaciones temporales múltiples y simultáneas, incluso entre distintas Plantas
  y Clientes; no exclusividad de Supervisor o Servicio por Planta (RN-001 y casos C/D).
- Periodicidad de reporte distinta de duración; `none` es sin reporte (RN-002).
  No elimina la obligación de Periodo vigente para operación (RN-003).
- RC-029 y v1.1 §13 sí describen la secuencia principal de estados. Se preserva
  esa evidencia; no se interpreta como una matriz completa ni un automatismo.
- Preservar histórico e integridad; autorización por asignación vigente también
  ante URL/ID directo. Sin cambios a roles, permisos ni módulos existentes.

Impacto futuro: relaciones 1:N, campos nullable explícitos, ausencia de
restricciones de exclusividad, conservación histórica y pruebas de acceso por
asignación. Estas reglas no están implementadas por este bloque.

### Decisiones técnicas derivadas, propuestas para revisión

- BIGINT UNSIGNED autoincremental y FK del mismo tipo que `plants.id`; FK
  `ON DELETE RESTRICT`, índice de soporte sin duplicados. Derivadas del esquema
  real y de la conservación del histórico; pendientes de implementación MV-022.
- Preferir VARCHAR(20) para ambos dominios, enums PHP respaldados por string,
  `casts()` y `Rule::enum`; fechas DATE con cast `date`. La fuente admite
  enum/string y no fija longitud: 20 es propuesta técnica, no regla de negocio.
  Evaluar CHECK de valores en MariaDB; los casts solos no protegen SQL directo.
- No agregar índices únicos sin aprobación. Evaluar `(plant_id, status)` solo
  al conocer consultas reales; no impedir servicios simultáneos.
- La fuente usa `maintenance_service_id` en tablas futuras; el `service_id` del
  resumen anterior es abreviatura conceptual. La precisión se registra en MV-021
  sin modificar ni implementar asignaciones/periodos.

Fundamento técnico consultado mediante Boost `search-docs`, Laravel 13:
[enum casts](https://github.com/laravel/docs/blob/13.x/eloquent-mutators.md#enum-casting),
[validación](https://github.com/laravel/docs/blob/13.x/validation.md) y
[migraciones](https://github.com/laravel/docs/blob/13.x/migrations.md).

### Decisiones funcionales pendientes (no son P-01…P-06)

Todas las siguientes requieren confirmación del responsable; ninguna se convierte
en restricción definitiva en MV-021. La columna de impacto indica cuándo resolver.

| Tema | Propuesta / pregunta concreta | Impacto en implementación y verificación |
|---|---|---|
| Fechas | Exigir fin >= inicio cuando exista; permitir servicio de un día y sin fin. No exigir fecha futura. | MV-022/023: validar alta y edición; probar igual, anterior, posterior y NULL; decidir CHECK de fechas. |
| Cliente/Planta inactivos | El bloqueo general de nuevas operaciones bajo Cliente inactivo ya está aprobado. Confirmar clasificación del alta de Servicio y exigir ambos activos al crear, sin cascada al desactivar. | MV-022/023: rechazo en puntos de escritura, lectura histórica y concurrencia; no asumir que FK/selector bastan. |
| Edición histórica | Definir correcciones de nombre/pedido/notas, cambios de Planta, fechas/frecuencia y reactivación del contexto. Proponer preservar propietario cuando exista operación. | MV-023/024 y módulos posteriores: no introducir bloqueo general, cascada o modificación retroactiva de cortes; concretar auditoría. |
| Duplicidad | Proponer no imponer unicidad de nombre o pedido; confirmar si se requiere distinguir duplicados accidentales dentro de una Planta. | MV-022/023: índices/validación; no confundir duplicado con simultaneidad; colación/normalización solo tras definir regla. |
| Pedido/contrato | Referencia textual opcional de 80 caracteres. Confirmar si se comparte entre Servicios, si identifica pedido o contrato indistintamente y su alcance de unicidad. | MV-022/023: sin generación, patrón, obligatoriedad por estado, vínculo ERP ni lógica comercial inferidos. |
| Estado inicial | Proponer `planned`; confirmar default y si se admite alta directamente en otro estado. | MV-022/023: default de BD y formulario coherentes; no inferirlo solo por la secuencia principal. |
| Transiciones | Conservar planned → active → completed/cancelled. Definir cancelación desde planned, reapertura, actores y efectos sobre periodos/asignaciones abiertos. | MV-024: matriz y pruebas; sin automatismos por fecha ni cierre cascada. |
| Frecuencia y `none` | Selección expresa. Confirmar anclaje semanal, quincenas calendario vs 14/15 días, meses, cortes parciales y cambios de frecuencia. Para `none`, definir periodos operativos y apertura/cierre sin reporte. | MV-029/030: RN-003 sigue vigente; no generar cortes ni un periodo perpetuo por inferencia. |
| Vigencia de asignaciones | Proponer contención dentro de fechas del Servicio; resolver extremos inclusivos, fin abierto, cambios retroactivos y finalización/cancelación. | MV-025/026: mantener solapamientos entre servicios; pruebas de bordes sin exclusividad. |
| Eliminación | Proponer denegar borrado de Servicios incluso sin dependencias; futuras FKs restrictivas protegen relaciones. | MV-022/023 y módulos posteriores: la FK a Plant por sí sola no impide borrar Servicio; no añadir SoftDeletes ni active. |
| Timestamps/auditoría | Aprobar o descartar created_at/updated_at (no enumerados en v1.1); RC-032 no define aquí campos concretos de actor. | Resolver antes de MV-022: timestamps convencionales o deshabilitarlos en Eloquent; no añadir columnas de auditoría sin definición. |

Recomendación: resolver primero fechas, inactividad, duplicidad/pedido, estado
inicial, timestamps y restricciones físicas para aprobar MV-022. Las decisiones
de transiciones, asignaciones y cortes pueden resolverse en sus actividades,
siempre antes de implementar el comportamiento afectado. No se altera el Gantt.
MV-018 continúa pendiente de autorización corporativa de Google Cloud Storage;
no bloquea el análisis de Servicios ni autoriza proveedor alterno.

## MV-024 — validación de transiciones de estado — 2026-11-06

Responsable: usuario responsable del proyecto. Referencia: solicitud adjunta
«KP GROUP — SEMANA 03 — MV-024 — Validar transición de estados de Servicio».
Estado: implementado y verificado en SQLite aislada; sin migraciones ni cambios
en MariaDB.

La matriz aprobada y ejecutada es:

- `planned → active`.
- `active → completed`.
- `active → cancelled`.
- Todo destino desde `completed` o `cancelled` queda rechazado.
- `planned → completed` y `planned → cancelled` quedan rechazados; la segunda
  permanece pendiente de decisión funcional y no se habilita.
- El mismo estado no produce escritura ni evento de cambio.

La lógica se centraliza en `MaintenanceService::canTransitionTo()` y
`MaintenanceService::transitionTo()`. Esta última utiliza una transacción y
bloqueo pesimista de la fila para reevaluar el estado persistido, evitando que
una instancia obsoleta o una solicitud repetida aplique una transición incorrecta.
No se añadió arquitectura de eventos, colas o tablas nuevas. El modelo conserva
la validación existente de atributos y fechas al guardar.

El Resource define tres acciones administrativas reutilizables en listado y
edición: iniciar, finalizar y cancelar. Sus condiciones de visibilidad no son el
control de seguridad: cada acción autoriza `update` nuevamente, y la operación de
dominio vuelve a validar la matriz. Supervisor sigue excluido por la Policy
administrativa de MV-023; no se agregan permisos ni se modifica el seeder.

No hay activación/finalización automática por fechas, modificación automática de
`end_date`, generación de Periodos, revocación de asignaciones, reapertura ni
acciones desde `planned` para cancelar. La coordinación futura con asignaciones,
acceso por vigencia, Periodos, captura, reportes y aprobaciones queda fuera de
MV-024. SQL directo, operaciones masivas o eventos deshabilitados pueden eludir
la lógica Eloquent; no se afirma protección universal.


## MV-021 / MV-029 / MV-030 — decisión aprobada de quincenas — 2026-11-04

**Estado:** aprobado. **Fecha de aprobación:** 4 de noviembre de 2026.
**Responsable:** usuario responsable del proyecto. **Referencia:** solicitud
«KP GROUP — Actualización de decisión funcional MV-021 / MV-029 / MV-030».
Esta decisión resuelve la alternativa de quincenas calendario frente a intervalos
de 14/15 días de la fila histórica «Frecuencia y `none`»; no aprueba los demás
pendientes de esa fila ni del modelo.

La periodicidad `biweekly` corresponde a **15 días naturales consecutivos**,
contados desde `maintenance_services.start_date`. El primer periodo inicia en
esa fecha y termina 14 días después, con ambos extremos incluidos. Cada periodo
posterior comienza al día siguiente del cierre del anterior. No se utilizan
quincenas de calendario (1–15 y 16–fin de mes).

Ejemplo aprobado para inicio del Servicio el 05/11/2026:

| Periodo | Inicio | Fin (incluido) |
|---|---|---|
| 1 | 05/11/2026 | 19/11/2026 |
| 2 | 20/11/2026 | 04/12/2026 |
| 3 | 05/12/2026 | 19/12/2026 |

La implementación corresponde a **MV-029/MV-030**, no a MV-021 ni MV-022.
Permanecen pendientes de definición:

- Tratamiento del último periodo parcial.
- Fechas de corte de reportes semanales y mensuales.
- Reglas para cambios posteriores de periodicidad.
- Recordatorios automáticos de captura por correo.

**Impacto:** MV-029/MV-030 deberán usar este anclaje y duración para delimitar los
periodos quincenales y validar continuidad, extremos inclusivos y cruces de mes
con el ejemplo aprobado. Esta decisión no exige cambios de esquema del Servicio
ni autoriza generación automática, formularios o notificaciones en este bloque.
El comportamiento de `none` sigue pendiente según el registro previo.


## MV-022 — aprobación e implementación del modelo — 2026-11-04

Responsable: usuario responsable del proyecto. Referencia: solicitud adjunta
«KP GROUP — SEMANA 03 — MV-022», apartados 2–10. Estado funcional: **MV-021
aprobado** con default planned, altas bajo Cliente/Planta activos, nombres y
pedidos repetibles, conservación sin eliminación física, end_date opcional y
mayor o igual a start_date, y timestamps convencionales. Sustituye esos pendientes
del registro inicial sin eliminar el historial. No aprueba reglas de reasignación,
reapertura ni modificación retroactiva del histórico.

Decisiones técnicas de este bloque:

- Validación en saving y control de infraestructura en creating con
  ValidationException, siguiendo las convenciones de modelos existentes.
  Las fechas se verifican también al guardar cambios, sin implementar un flujo
  de edición ni restricciones adicionales de reasignación/estado.
- Enums PHP string y almacenamiento VARCHAR(20). Rule::enum valida atributos
  persistibles en saving; los casts no son una validación completa. Asignar un
  string inválido directamente a un cast enum puede lanzar ValueError antes
  del evento; una fecha no interpretable puede fallar durante su cast. El futuro
  formulario deberá validar entradas antes de asignarlas al modelo.
- CHECK evaluado y no añadido: Blueprint instalado no ofrece un método dedicado
  de CHECK; añadirlo después de crear tabla exigiría SQL específico y SQLite no
  ofrece el mismo ALTER TABLE ADD CONSTRAINT que MariaDB. No introducir DDL no
  verificado en MariaDB ni reconstrucción de tabla para estas pruebas. Se
  mantienen validación Laravel, NOT NULL, FK restrictiva y default; no se afirma
  garantía física de fechas, dominios ni longitudes en SQLite.
- Borrado de instancias denegado en deleting. SQL directo, borrado masivo y
  operaciones sin eventos pueden eludir esta protección; no se añaden triggers,
  permisos de BD ni Policies operativas. Los futuros puntos de escritura deberán
  respetar esta frontera. FK a Planta protege al padre, no al Servicio.
- Lectura histórica sin scope global de activos; desactivar infraestructura no
  altera Servicios. Comprobación de activos e INSERT no son atómicos; concurrencia
  pendiente para escritores futuros. No se modifican otros modelos salvo relación
  inversa en Plant, ni migraciones previas.

Impacto futuro confirmado: planned es independiente del Programa; pedido/contrato
no otorga acceso. Responsable autorizado configura periodicidad al crear Servicio.
Supervisores operarán solo sobre asignaciones vigentes, aunque se superpongan entre
Plantas; acceso directo si tienen una, elección si tienen varias y control por ID
(MV-025…028). Sin implementación de esos flujos aquí.
Quincenas de 15 días naturales desde start_date se implementarán en MV-029/MV-030;
último periodo parcial y cortes semanales/mensuales/cambios siguen pendientes.
Recordatorios por correo se registran como requisito futuro dependiente de
Periodos y Programa de trabajo, no como funcionalidad aprobada para ejecutar ahora.
MV-018 conserva el pendiente corporativo de GCS y no bloquea MV-022.


## MV-023 — interfaz y autorización administrativa — 2026-11-04

Responsable: usuario responsable del proyecto. Referencia: solicitud adjunta
«KP GROUP — SEMANA 03 — MV-023», apartados 2–10. Estado: decisiones aprobadas
implementadas en el Resource, sin ampliar módulos ni modificar esquema.

- Planta fija en edición durante MV-023. Cliente/Planta son informativos; el
  servidor descarta plant_id, client_id y status del payload de edición y solo
  admite los seis campos administrativos aprobados. Un intento de reasignar
  mediante campos manipulados no cambia propietario; no se rechazan por ello
  otras correcciones válidas. La reasignación permanece pendiente de decisión
  independiente. No se añade esa restricción al modelo para otros escritores.
- Estado informativo: creación fuerza planned y edición conserva el estado
  persistido. No existe un campo editable status ni acciones de transición.
- Cliente auxiliar no se deshidrata ni persiste. Se validan existencia/actividad
  y pertenencia de Planta al Cliente en servidor. La validación Eloquent MV-022
  permanece intacta. Infraestructura inactiva impide alta, pero no lectura ni
  corrección administrativa de Servicios existentes.
- Se reutilizan enums mediante HasLabel nativo de Filament, con todas las
  etiquetas españolas aprobadas, sin nuevos valores de frecuencia/estado.

### Permisos inspeccionados y restricción provisional

Boost confirmó permisos web `maintenance.service.view` y
`maintenance.service.manage`: Administrador y Jefe de supervisores tienen ambos;
Supervisor tiene view, coincidiendo con RolePermissionSeeder. El permiso view
por sí solo no distingue consulta operativa de acceso administrativo global.

Se reutilizan los permisos existentes con una condición administrativa temporal
explícita: viewAny/view requieren rol Administrador o Jefe (guard web) y
maintenance.service.view; create/update requieren además maintenance.service.manage.
La Policy aplica a navegación, rutas directas y operaciones Livewire; delete,
deleteAny, restore/restoreAny y forceDelete/forceDeleteAny devuelven false.
No se modificaron permisos, roles ni seeder. La condición adicional por rol aplica
la alternativa expresamente autorizada por la solicitud para evitar conceder el
catálogo global al Supervisor. No se usó ocultamiento de menú como único control.

MV-027/MV-028 deberá integrar el alcance operativo definitivo por asignación
vigente; esta Policy administrativa no lo implementa. Pedido/contrato no otorga
acceso. Las pruebas cubren retirada de rol después de abrir formularios.

### Límites y dependencias

Edición de fechas/frecuencia permitida en este bloque sin alterar relacionados;
definir efectos antes de operar con Periodos existentes. No se resuelven cierres
parciales, cortes semanales/mensuales ni cambios de periodicidad sobre operación.
planned es independiente del Programa; biweekly conserva la regla de 15 días
naturales inclusivos desde start_date para MV-029/MV-030. none no elimina Periodos
operativos. Sin transiciones MV-024, asignaciones MV-025/026, recordatorios,
programas, actividades, inventario, fotografías ni reportes.
MV-018 continúa pendiente de autorización corporativa de Google Cloud Storage.
## MV-025 — diseño de asignaciones Supervisor–Servicio — 2026-11-06

Responsable del análisis: Codex. Responsable de aprobación funcional: usuario responsable del proyecto. Referencia: solicitud «KP GROUP — SEMANA 03 — MV-025». Estado: diseño documental; no se autoriza todavía MV-026 ni se crean tablas, modelos o permisos.

### Reglas confirmadas

- RN-001 permite varias asignaciones vigentes de un Supervisor a Servicios distintos, incluso en Plantas o Clientes distintos, con fechas superpuestas. No existe exclusividad global.
- RC-002 define asignaciones con inicio, fin opcional y `active`; no vincula permanentemente al Supervisor con la Planta.
- RC-003/RC-035 exige acceso por asignación vigente, autenticación, roles/permisos y protección ante URL o identificador directo. Administrador y Jefe consultan transversalmente; Supervisor opera solo sobre asignaciones vigentes.
- RC-029 conserva los estados de Servicio de MV-024. Finalizar o cancelar no implica borrar historia ni cerrar asignaciones automáticamente.
- RC-032 exige trazabilidad donde sea relevante y RC-034 protege registros históricos relacionados.

### Propuestas técnicas

- Tabla `maintenance_service_supervisors` con `id`, `maintenance_service_id`, `user_id`, `start_date`, `end_date`, `active`, timestamps; FKs obligatorias a `maintenance_services` y `users`, ambas `ON DELETE RESTRICT`. No `supervisor_id` en Servicios, FK a Plant desde la asignación ni cascada histórica.
- Modelo intermedio Eloquent completo favorecido por PK propia, `active`, fechas y auditoría; relaciones `belongsTo` a Servicio/User y `hasMany` inversas. Una navegación N:M con `using()` podrá añadirse si facilita consultas.
- Validación de `end_date >= start_date`, intervalos inclusivos y fecha de consulta explícita. Índices compuestos para usuario/estado/vigencia y servicio/estado/vigencia; no UNIQUE temporal simple.
- Para el mismo par Servicio–Supervisor, detectar solapamientos en aplicación y exigir justificación o rechazar el intervalo según regla aún no aprobada. Sí se permiten solapamientos entre Servicios distintos e intervalos históricos consecutivos.
- Validar en alta que `user_id` tenga rol Supervisor y que el Servicio exista. La continuidad del rol, desactivación de User y correcciones históricas deben definirse; retirar un rol no borra una asignación histórica.
- Acceso futuro requiere User autenticado, rol Supervisor, asignación activa y vigente, Servicio `active` y Periodo vigente cuando aplique. Es propuesta para MV-027/028, no Policy implementada ahora.

### Decisiones pendientes antes de MV-026

1. Rechazar todo solapamiento del mismo par o admitir intervalos simultáneos con motivo/auditoría.
2. Precedencia entre `active=false` y establecer `end_date`; conservación de fechas al desactivar.
3. Contener asignaciones entre `MaintenanceService.start_date/end_date` o permitir asignaciones preparatorias/posteriores.
4. Permitir altas para Servicios `planned`, `completed` o `cancelled` y límites de corrección histórica.
5. Auditoría adicional de creador, modificador, motivo y cambios de fechas.
6. Tratamiento de un User que pierde rol Supervisor, se desactiva o sale de la organización.
7. Respuesta de interfaz para Supervisor autenticado sin asignaciones.
8. Confirmar si captura requiere siempre Periodo vigente también con `report_frequency=none`; RN-003 sugiere que sí.

La propuesta para MV-026 es implementar primero modelo intermedio, FKs restrictivas, fechas inclusivas, índices y validación de rol/estado; después altas, historial, desactivación y corrección con autorización servidor. No avanzar hasta resolver estas preguntas. MV-018 sigue pendiente de GCS y no bloquea este diseño.

## MV-026 — implementación de asignaciones Supervisor–Servicio — 2026-11-06

Responsable de implementación: Codex. Aprobación funcional: usuario responsable del proyecto. Referencia: solicitud «KP GROUP — SEMANA 03 — MV-026 — Implementar asignaciones Supervisor–Servicio con vigencia».

Se implementó `maintenance_service_supervisors` con FKs obligatorias y restrictivas, fechas inclusivas, `active=true` por defecto y timestamps. El modelo intermedio tiene fillable explícito, casts, relaciones tipadas y validación de existencia, fechas y rol `Supervisor` en guard `web`. No se concede el rol, no se imponen estados del Servicio, no se contiene la asignación a las fechas del Servicio y no se añadió UNIQUE temporal.

Se permiten solapamientos entre Servicios distintos y registros repetidos o superpuestos del mismo par, conforme a la decisión pendiente de MV-025. `active=false` conserva las fechas y el registro. La eliminación Eloquent se bloquea para conservar histórico; las FKs protegen además borrados directos. No se implementaron roles, permisos, Policies, scopes, Resources, notificaciones, generación de periodos ni cambios de estado.

La validación basada en eventos Eloquent puede omitirse mediante SQL directo o actualizaciones masivas. SQLite aislada verifica relaciones y reglas de dominio, pero no sustituye una comprobación MariaDB de índices, concurrencia o diferencias del motor.

### Verificación

- Prueba focalizada: **12 pruebas, 27 aserciones, todas aprobadas** en SQLite `:memory:` con FKs activas.
- Se cubrieron relaciones, casts, factory, múltiples Servicios/Plantas, solapamientos permitidos, historial repetido, límites inclusivos, fin abierto, desactivación, FKs inexistentes, rol no Supervisor, fechas inválidas, restricciones de borrado y conservación del estado del Servicio.
- No se ejecutaron migraciones, seeders ni escrituras contra MariaDB.

Se mantienen pendientes: contención con fechas del Servicio, reglas para estados `planned/completed/cancelled`, solapamientos del mismo par con motivo o rechazo, auditoría adicional, pérdida posterior del rol y precedencia entre `active` y `end_date`. MV-027/MV-028 implementará autorización e interfaz; MV-029/MV-030 implementará Periodos.

## MV-027 — autorización implementada por asignación vigente — 2026-11-10

Responsable de aprobación: usuario responsable del proyecto. Implementación: Codex. Referencia: solicitud adjunta «KP GROUP — MV-027 — Servicios y programa — Aplicar autorización por servicio vigente», que corrige expresamente el alcance anterior de solo diseño; documentación funcional v1.1 §§2, 4/RN-001, 9.1, 13 y AC-01; decisiones MV-024…026. Impacto: modelos, Policy, Resource de Servicios, pruebas y documentación existente; sin cambio de esquema ni permisos.

Decisiones confirmadas en esta solicitud:

- Consulta del Supervisor = rol `Supervisor` web + `maintenance.service.view` + una misma fila habilitada e inclusivamente vigente para usuario/Servicio. Sin excepción histórica al vencer. Administrador/Jefe conservan consulta global y precedencia en usuarios multirrol, con permisos; no se usa `before()`.
- La fecha proviene del reloj servidor en la zona configurada (UTC); no se modifica la zona ni se admite fecha de autorización del cliente. `active=false` niega alcance aunque las fechas coincidan. Perder rol o permiso también lo niega, preservando la fila.
- Consulta permitida en los cuatro estados dentro del alcance. Nuevas operaciones requieren `active`, permiso específico y condiciones propias; Cliente inactivo las bloquea conforme a la regla ya aprobada. No se introducen límites por fechas del Servicio. Ningún estado/asignación cambia automáticamente.
- La administración de Servicios conserva MV-023/MV-024: crear/editar/transicionar solo Administrador/Jefe con view/manage; Supervisor denegado aunque tenga manage. Eliminaciones/restauraciones continúan denegadas.

Decisiones técnicas: scopes locales `currentFor` y `visibleTo`, Policy compartiendo consulta, `EXISTS` para no duplicar, carga anticipada de Planta/Cliente, vista mínima `ViewRecord`, filtros relacionados limitados y URLs resueltas por el mismo Resource. Las rehidrataciones Filament 5.10.3 vuelven a resolver el registro y comprobar acceso. No se confía en estado de sesión, atributos cargados de asignaciones ni identidad enviada por navegador. La precondición `operate` no autoriza un módulo futuro por sí sola: el código servidor fija el permiso y debe comprobar Periodo y reglas particulares.

Pendientes preservados: excepción histórica tras vencimiento, contención de asignaciones por fechas del Servicio, motivos/restricciones de solapamiento del mismo par, auditoría y corrección histórica, reglas de Periodos y condiciones particulares de capturas futuras. No bloquean esta implementación acotada. La gestión de asignaciones y MV-028 no se iniciaron.

MariaDB: lectura mediante Boost del registro de migraciones confirmó `2026_11_06_203239_create_maintenance_service_supervisors_table`, lote **9**, y Servicios en lote **8**. Esto acredita su registro como aplicada; no es una validación de datos reales ni una prueba funcional MariaDB. No se ejecutaron migraciones, seeders ni escrituras en esa conexión. MV-027 no requiere migración ni actualización de permisos.

## MV-029 — modelo de Periodos y aclaración de fechas — 2026-11-10

Responsable funcional: usuario responsable del proyecto. Implementación: Codex. Referencias: solicitud «KP GROUP — MV-029 — Modelar periodos de servicio»; v1.1 §7, página 12, §§3.1/8/13; RN-003/014; RC-013/022/030/032; aclaración explícita «Confirmar ambas propuestas» en esta conversación.

**Aclaración aprobada:** validar `end_date >= start_date`, permitiendo un día para no quincenales. La validación de duración/anclaje/continuidad quincenal se implementará en apertura MV-030, junto a las reglas que correspondan sobre correcciones y último parcial aún pendientes. No se modifica la decisión funcional del 04/11 de 15 días inclusivos; se precisa la separación entre persistencia MV-029 y apertura MV-030. No se implementa MV-030 aquí.

**Decisiones técnicas derivadas de fuente y alcance:**

- Elegir `maintenance_periods` / `MaintenancePeriod`, nombres documentados, en lugar del candidato `maintenance_service_periods`. `created_by` y los tres hitos temporales están expresamente en la fuente: no son campos añadidos por costumbre ni implican vínculo propietario al Supervisor.
- `end_date` y `created_by` obligatorios conforme a la tabla conceptual; solo hitos figuran nullable. Estado VARCHAR(20), enum PHP de cinco valores; se exige explícitamente sin presumir un default en BD. La factory usa Open como fixture, sin automatizar el proceso.
- Timestamps convencionales autorizados en la solicitud. FKs restrictivas a Servicio y User para impedir pérdida de periodos por borrado del padre; nombres `mp_service_fk`/`mp_creator_fk`. PK y soporte de FKs, sin UNIQUE ni índices especulativos.
- Validación en saving y bloqueo de eliminación Eloquent en deleting siguiendo MV-022/MV-026. Sin trigger ni CHECK: SQL directo/operaciones masivas pueden omitir orden de fechas, pertenencia de estado o bloqueo de eliminación de Periodo. Se distinguen con pruebas las FKs/NOT NULL físicos de las validaciones del modelo.
- Relaciones `service`, `creator` y `MaintenanceService::periods`; sin relaciones a actividades/inventarios/reportes todavía inexistentes. Creador no se infiere del usuario autenticado ni otorga autorización.
- Sin Policy nueva porque no se expone el modelo por rutas/Filament ni hay exigencia de crearla en MV-029. Antes de cualquier exposición futura, autorizar al Servicio padre y permiso de acción; no usar `created_by` para saltar MV-027.

**Pendientes que no bloquean este esquema:** solapamiento y duplicidad del mismo Servicio, continuidad/huecos no quincenales, rango del Servicio, último parcial, cortes semanales/mensuales, none, numeración si se requiriera, correcciones e inmutabilidad por estado, reglas de apertura según estado del Servicio/infraestructura y ejecución del flujo RC-030. El bloqueo aprobado de nuevas operaciones bajo Cliente inactivo permanece; su clasificación/validación en el flujo de apertura corresponde al trabajo futuro, no se presume autorización a partir de la existencia del modelo. No se agregan pruebas que aprueben esos comportamientos pendientes.

**Conservación:** no borrar Periodos por cambios de Supervisor o estados del Servicio; no cerrar ni generar automáticamente. El esquema conserva la identidad de corte necesaria para RN-014/RC-013 y el futuro reporte único RC-022, sin implementar inventarios, reportes o folios.

## MV-030 — apertura y cierre controlados — 2026-11-11

Responsable funcional: usuario responsable del proyecto. Implementación: Codex. Referencias: solicitud «MV-030 — Implementar apertura y cierre base de periodos», confirmaciones expresas de apertura y cierre recibidas en esta conversación; decisión quincenal del 04/11; aclaración MV-029; v1.1 §13 y RC-030. Estas decisiones resuelven los pendientes de MV-029 solo en el alcance indicado.

- Apertura: `maintenance.period.manage` y acceso al Servicio conforme a MV-027; Servicio `active`, Cliente activo. Fechas manuales obligatorias, formato `Y-m-d`, fin ≥ inicio, dentro de vigencia del Servicio, extremos inclusivos. Rechazar duplicados y cualquier solapamiento del mismo Servicio, independientemente del estado del periodo existente. Fechas coincidentes entre Servicios permitidas.
- `weekly`, `monthly`, `none`: sin duración fija ni continuidad obligatoria; se permite un día y huecos. No generar calendarios ni inferir un reporte a partir de `none`.
- `biweekly`: 15 días naturales inclusivos; primer corte inicia en `MaintenanceService.start_date`; siguiente empieza al día posterior al último fin y conserva el anclaje. Sin huecos, duplicados ni solapamientos. Bloquear cortes que rebasen el fin del Servicio y cortes acortados: **último parcial todavía pendiente**, sin redondeo ni ajuste automático.
- Apertura fija `Open` y creador igual al actor autenticado entregado por código servidor; no acepta estado, creador, Servicio alternativo ni hitos desde el payload. No asigna Supervisor.
- Cierre: únicamente `Approved → Closed`, permiso `maintenance.period.manage` y acceso vigente al Servicio. Excepción aprobada: puede cerrar con Servicio finalizado/cancelado o Cliente inactivo. La comprobación usa autorización de lectura del Servicio y permiso de acción, no `operate`, que exige nueva operación activa. La excepción no cambia las reglas de apertura ni concede acceso histórico a un Supervisor con asignación vencida.
- Registrar `closed_at` con la zona horaria de aplicación dentro de la misma transacción. Rechazar cierre duplicado y conservar fecha original. No aprobar, enviar, generar reportes, mover inventarios ni modificar actividades/evidencias. No alterar otros campos históricos salvo estado, cierre y `updated_at` convencional.
- `MaintenancePeriodLifecycle` concentra operaciones de aplicación y validaciones de negocio, `MaintenancePeriodPolicy` reutiliza la autorización del Servicio. Sin rutas, UI, permisos nuevos ni cambios de esquema.
- Serialización por fila del Servicio (`FOR UPDATE`), incluso si todavía no tiene periodos. Apertura mantiene locks compartidos de Planta/Cliente: compatibles entre Servicios independientes y excluyentes frente a cambios de esos registros durante la operación. Cierre bloquea después la fila del Periodo. Revalidar estado, autorización y fechas dentro de la transacción; excepciones revierten las escrituras.
- Integración transaccional: invocar normalmente como operación autónoma. En MariaDB se rechaza una transacción externa salvo que su aislamiento de sesión sea `READ COMMITTED`: una instantánea externa `REPEATABLE READ` podría preceder al bloqueo y omitir un periodo recién confirmado. La clase no cambia el aislamiento de la conexión. El llamador externo debe configurar `READ COMMITTED` antes de iniciar su transacción, sin sobrescribir el aislamiento por transacción. Las lecturas de Periodos no bloquean rangos vacíos de índices, evitando bloquear innecesariamente Servicios independientes.
- Protección del modelo: `performUpdate` bloquea y consulta el estado persistido antes del UPDATE; rechaza guardar modificaciones sobre Closed incluso desde instancias antiguas o mediante `saveQuietly`. No es un trigger: SQL directo, Query Builder y actualizaciones masivas pueden omitir estas reglas. Los futuros puntos de entrada deben usar las operaciones controladas y el actor autenticado, nunca aceptar su identidad del navegador.

Pendientes conservados: último corte parcial, corrección histórica/reapertura, cambios de periodicidad/anclaje con periodos existentes, generación automática, aprobación/envío/revisión funcional, reporte e inventario final. MV-030 no corrige registros existentes ni anticipa esos módulos.

## MV-031 — catálogo global de categorías de actividad — 2026-11-11

Responsable funcional: usuario responsable del proyecto. Se confirma que únicamente los roles `Administrador` y `Jefe de supervisores` administran el catálogo global: crear, editar, activar y desactivar. El `Supervisor` puede consultar únicamente categorías activas para usarlas en operaciones. `maintenance.activity.update` no concede administración del catálogo.

Se agregan permisos Spatie separados: `maintenance.activity-category.view`, `maintenance.activity-category.create` y `maintenance.activity-category.update`. Los tres roles reciben consulta; solo Administrador y Jefe reciben creación/actualización. La Policy y el Resource validan estos permisos en servidor; ocultar acciones no es la frontera de seguridad. No se modifica la matriz de permisos de captura/actualización de actividades.

La tabla `maintenance_activity_categories` usa `name` VARCHAR(100) único, `description` opcional, `active` booleano por defecto verdadero y `sort_order` entero no negativo por defecto cero. La fuente v1.1 documenta directamente `name` y `active`; `description` y `sort_order` se incorporan por la solicitud MV-031 como extensión explícita de administración, sin crear código, unidad, ubicación ni comportamiento de inventario. El modelo normaliza espacios exteriores, ofrece consulta activa ordenada y rechaza eliminación física para conservar referencias históricas futuras.

Las categorías son globales y reutilizables; no se vinculan todavía a Servicios, Periodos, Supervisores, actividades ejecutadas ni programas. La planificación de cada Servicio se implementará posteriormente y podrá referenciarlas sin imponer actividades a otros Servicios. P-01 (subopciones) y las decisiones de tipos/unidad/ubicación/inventario siguen pendientes y fuera de MV-031.

## MV-032 — conceptos, subopciones y unidades — 2026-11-11

Responsable funcional: usuario responsable del proyecto. Se implementan tres catálogos globales reutilizables: `MaintenanceActivityConcept`, `MaintenanceActivitySuboption` y `MaintenanceUnit`. Concepto pertenece obligatoriamente a una categoría; subopción pertenece obligatoriamente a un concepto. Los nombres son únicos dentro de su padre, permitiendo repetirlos bajo categorías/conceptos diferentes. Las FKs son restrictivas y los modelos rechazan eliminación física.

Conceptos y subopciones tienen nombre de hasta 160 caracteres, descripción opcional, `active` y `sort_order`; unidades tienen nombre de hasta 100, símbolo de hasta 20, descripción opcional, `active` y `sort_order`. Nombre y símbolo de unidad son únicos globalmente como igualdad textual bajo la colación de la base; no se inventa una equivalencia semántica entre símbolos. Se normalizan espacios exteriores y se permite desactivar conservando histórico.

Se agregan permisos separados `maintenance.activity-concept.*`, `maintenance.activity-suboption.*` y `maintenance.unit.*` para view/create/update. Administrador y Jefe de supervisores reciben gestión; los tres roles reciben consulta operativa. Las Policies exigen rol y permiso, y Supervisores solo consultan registros activos cuya cadena padre también esté activa. No se altera la autorización existente de captura de actividades.

La unidad se mantiene independiente porque la fuente no decide si un concepto tiene una unidad predeterminada, varias unidades o si la selección vive en la actividad planificada. No se añaden `code`, `unit_of_measure`, `location_type` ni `inventory_behavior` al concepto: esos campos aparecen en el diseño conceptual futuro y sus reglas siguen pendientes (incluidos P-01 y la tensión `either/none`). No se crean relaciones con Servicios, Periodos, programas, inventarios o actividades ejecutadas.

## MV-032-A — códigos y unidad predeterminada por concepto — 2026-11-12

Responsable funcional: usuario responsable del proyecto. MV-032-A corrige el límite anterior: cada concepto puede tener un `code` textual nullable de hasta 30 caracteres y una `maintenance_unit_id` nullable. Se agregó una migración incremental; no se modificó la migración original de MV-032. La FK hacia `maintenance_units` es restrictiva y un índice no único soporta la búsqueda por código.

El código se normaliza recortando sus extremos, conserva formato y ceros significativos, y no se autogenera. No se creó `UNIQUE(code)`: no se encontró `Formatos para Servicios - 2026.xlsx` en las fuentes del repositorio y los documentos consultados no establecen el ámbito de unicidad. La decisión queda pendiente de confirmar contra el catálogo oficial.

La unidad predeterminada se selecciona exclusivamente desde el catálogo de unidades. Se permite ausencia de unidad para compatibilidad histórica. Una nueva asignación debe usar una unidad activa; una relación previa permanece válida al desactivarse la unidad y puede consultarse o corregirse por los roles administradores. Esta corrección no agrega permisos, inventario, planificación, actividades ejecutadas ni snapshots; el futuro módulo de captura deberá conservar los valores históricos que aplique.

## MV-059 — catálogo global de materiales y habilitación por Planta — 2026-12-07

Responsable funcional: K&P Group, solicitud MV-059. Se aprueba un catálogo
maestro global de materiales y que cada código KP sea una identidad independiente:
en particular, `N` y `R` son materiales distintos aunque compartan descripción y
no se convierten automáticamente. El código oficial es único globalmente, usa una
PK técnica independiente y conserva referencias históricas.

La selección operativa por Planta se diseña como relación futura única
Planta–Material, no como copia del maestro. Sus estados son no agregado,
habilitado y deshabilitado; habilitar, deshabilitar y reactivar son independientes
por Planta, no generan existencias o movimientos y reactivar reutiliza la relación
histórica. Se prohíbe borrar la relación por una baja local.

Pendientes expresos antes de implementar: unidad oficial por material, efecto
operativo de una baja global sobre relaciones locales previamente habilitadas,
auditoría por usuario y cualquier condición de saldo adicional a la identidad
`N/R`. La fuente de catálogo no está en el repositorio; KP077 y KP257 requieren
revisión humana previa a una importación. MV-059 no implementa tablas, modelos,
permisos, importación ni inventario; el detalle está en
`diseno-catalogo-materiales-mv059.md`.

## MV-060 — alta restringida de materiales globales — 2026-12-07

Responsable funcional: K&P Group, solicitud MV-060. Se implementa únicamente el
maestro global `materials`: PK técnica; `code` KP único global, obligatorio,
normalizado a mayúsculas sin espacios externos y no editable después del alta;
`name` obligatorio no único; `material_group_id` obligatorio con FK restrictiva a
`material_groups`; `type` obligatorio `N`/`R`; `unit_id` obligatorio y FK
restrictiva a `maintenance_units`; e `is_active` global, activo por defecto. `N`
y `R` conservan códigos e identidades independientes; no hay conversión,
cantidades, existencias ni movimientos.

Corrección aprobada antes de aplicar migraciones operativas: los grupos pasan de
`ENUM` a catálogo global administrable `material_groups` con `name` único,
`is_active` y timestamps. La instalación inicial autorizada es Durmientes, Riel,
Accesorios, Elementos de Herraje y Otros, mediante `MaterialGroupSeeder`
idempotente: no reemplaza IDs, nombres, estados ni grupos adicionales existentes.
La inicialización operativa queda pendiente de ejecutar después de la migración
autorizada. El nombre se recorta al guardar y el modelo rechaza equivalencias por
mayúsculas/minúsculas; MariaDB configurada usa `utf8mb4_unicode_ci`, por lo que el
índice único también es insensible al caso y a espacios finales. La unidad y el
grupo se eligen sólo entre catálogos activos; un material histórico puede
conservar un grupo inactivo al editar otro atributo, pero no reasignarlo ni usarlo
en altas nuevas.

El estado global inactivo preserva el registro, el código y cualquier referencia
histórica; no altera futuras asociaciones por Planta, existencias o movimientos,
ni reactiva asociaciones locales al volver a activarse. La administración del
Resource Filament del panel `/admin` queda restringida a Administrador mediante
Policies y permisos `maintenance.material.*` y `maintenance.material-group.*`;
Jefe de supervisores conserva consulta y Supervisor no accede al panel
administrativo ni puede administrar el catálogo. Las Policies protegen URL directa
y Livewire. No hay acciones de borrado en los Resources: el evento Eloquent
`deleting` rechaza sólo el borrado mediante instancias Eloquent, no Query Builder
ni SQL directo. Las FKs restrictivas protegen grupos referenciados, pero no
sustituyen un control de BD para borrar un grupo sin referencias; no se agregan
triggers ni bloqueos globales fuera del modelo.

La unidad se elige sólo entre unidades activas existentes. El formulario resuelve
`Pieza (pza)` por nombre y símbolo, sin ID fijo; si no está disponible, no se
puede guardar sin seleccionar una unidad activa. No se crean unidades ni
materiales a partir de la fuente externa, ni se infieren unidades o conversiones.

Pendientes: confirmar operativamente Pieza para materiales no discretos, recibir y
depurar el catálogo oficial —incluidos KP077 y KP257— y definir la dimensión de
condición de futuros saldos. La relación `plant_materials` se implementa en
MV-061 bajo la decisión siguiente.

## MV-061 — material habilitado por Planta — 2026-12-08

Responsable funcional: K&P Group, solicitud MV-061. `plant_materials` representa
la habilitación local con identidad técnica estable: `plant_id` y `material_id`
son FKs obligatorias y restrictivas; `is_enabled` es booleano con valor inicial
verdadero; y el único compuesto `(plant_id, material_id)` impide duplicados. No
guarda código, descripción, grupo, tipo, unidad, saldo, condición ni movimientos.
No se añadieron índices adicionales: la FK de `material_id` y el prefijo de Planta
del único compuesto cubren las consultas previstas; `is_enabled` no justifica por
sí solo un índice de baja selectividad.

`Plant::plantMaterials()` y `Material::plantMaterials()` exponen únicamente la
relación sin filtros implícitos. La disponibilidad de uso ordinario se consulta de
forma explícita: material global activo, asociación existente y `is_enabled=true`.
La baja global preserva la fila y su estado local; la reactivación global tampoco
reactiva una baja local. Habilitar/reactivar exige material global activo;
deshabilitar sólo cambia el indicador local. Repetir una operación no crea otra
fila y reactivar conserva el mismo ID. Nuevo y Recobro siguen siendo materiales
independientes por Planta.

La asociación no admite cambio ordinario de Planta o material ni borrado mediante
instancias Eloquent; las FKs restrictivas preservan referencias. No se agregaron
auditoría de actor, saldos, movimientos, inventario ni interfaz Filament. La
autorización reutiliza `maintenance.plant-material.manage` junto con el alcance
actual de actualización de Planta: Administrador y Jefe de supervisores pueden
operar; Supervisor queda denegado. MV-061 modela y prueba la relación; la
administración visual queda expresamente diferida a MV-062.

## MV-062 — interfaz de materiales habilitados por Planta — 2026-12-08

La administración se resuelve en la página dedicada de Planta
`/admin/plants/{record}/materials`; no se crea un catálogo, panel ni permiso nuevo.
Administrador y Jefe de supervisores requieren `manageMaterials` sobre la Planta;
Supervisor queda denegado. La página deriva la Planta de la ruta, reautoriza cada
solicitud y sólo permite confirmar cambios cuando Planta y Cliente siguen activos.

El Catálogo general consulta `materials` paginadamente y muestra código,
descripción, grupo, tipo N/R, unidad, estado global y estado local; admite búsqueda
por código/descripción y filtros de grupo, tipo y estados. La segunda vista muestra
los habilitados de la Planta. Las selecciones se guardan como diferencias de IDs en
Livewire, por lo que sobreviven páginas, filtros, búsquedas y cambio de vista sin
cargar el catálogo completo. Los controles masivos se limitan explícitamente a la
página actual; no hay selección implícita de todos los resultados.

Guardar valida de nuevo IDs, permiso, Planta, Cliente y estado global antes de una
transacción. Sólo habilita/reactiva o deshabilita las diferencias explícitas:
reutiliza `PlantMaterial::enable()`/`disable()`, conserva la fila e identidad,
nunca elimina ni usa `sync()`. Los materiales globalmente inactivos se muestran
pero no se pueden habilitar. No se crean saldos, movimientos, recobros operativos
ni cambios sobre el catálogo maestro.

## MV-034 — base del programa por Servicio — 2026-11-17

Responsable funcional: usuario responsable del proyecto. Implementación y decisiones
técnicas: Codex. Referencia: solicitud adjunta «MV-034 — Implementar programa de
trabajo por servicio», §§4–10 y 12–16. Contrastados v1.1 RF-012 y tablas de
programa/ejecución, RN-004/006/007 y RC-004/005/007/031/032 del PDF de reglas.

La solicitud actual da precedencia al programa general del Servicio frente a
RC-005 (programa por Periodo). Autoriza expresamente posponer distribución temporal
si no está definida. La propuesta inicial permanece como antecedente, no como una
segunda estructura implementada. No se encontró `Formatos para Servicios - 2026.xlsx`;
no se presume validación contra ese catálogo/formato oficial.

Decisiones técnicas dentro del alcance delegado:

- Partidas directas al Servicio; no encabezado sin atributos propios aprobados.
- Cantidad positiva DECIMAL(12,2), sin conversiones; unidad requerida seleccionable,
  sugerida por la predeterminada activa del concepto. No existe una matriz aprobada
  de unidades permitidas por concepto y no se inventa.
- Ubicación opcional única: vía, tramo o cambio de la Planta; sin selección significa
  por definir. No se autoriza aquí ejecución sin ubicación ni se resuelve RN-004
  mediante una matriz de tipos inventada.
- Nuevas referencias activas; referencias inactivas sin cambios permanecen válidas.
  Subopción siempre perteneciente al concepto. Etiquetas mínimas copiadas al elegir
  referencias para preservar lo programado frente a renombres; no se copia todo
  el catálogo ni se incorpora un subsistema de versiones.
- No eliminación física de partidas desde aplicación. No estados de programa,
  aprobación ni cancelación inventados; el ciclo conceptual RC-031 queda pendiente
  de concretar junto a distribución y uso por actividades ejecutadas.
- Permisos `maintenance.program.view/manage`: consulta para los tres roles;
  gestión solo Administrador y Jefe, con autorización del Servicio. No cambia
  `maintenance.activity.create/update` del Supervisor.

**Excepción funcional aprobada:** el 17-11-2026 el responsable respondió «Sí,
Planeados y Activos». Crear y editar partidas se permite en ambos estados con
Cliente activo. Terminados/Cancelados y Cliente inactivo siguen siendo de consulta
para usuarios autorizados. La excepción reside exclusivamente en la Policy del
programa; `acceptsNewOperations()` y las reglas de apertura de Periodos no cambian.

Pendientes: asignación temporal y último corte parcial (sin
alterar MV-030); matriz concepto/ubicación; trabajo general de Planta; congelación,
revisiones y vínculo uno-a-muchos con ejecución. La base no garantiza por sí sola
histórico de futuras actividades: ese módulo deberá conservarlo al implementarse.

### MV-036 — decisiones adoptadas — 2026-11-23

Se aprueba el ciclo manual `draft → active → completed`, sin aprobación ni
reapertura. En Activo, cambios sustanciales y cancelación exigen motivo y revisión;
orden/notas son eventos administrativos. Esto no altera Servicios, Periodos,
actividades, inventario ni reportes.
## MV-037 — muestra PDF institucional preliminar — 2026-11-23

Responsable funcional: usuario responsable del proyecto. Se adopta una muestra de
Programa de trabajo en carta horizontal basada en la referencia de Registro de
Actividades: azul marino `#10095B`, gris `#777777`, cuadrícula técnica y bordes
oscuros. Es preliminar, sin folio oficial, y no certifica ejecución.

Se instaló con autorización `barryvdh/laravel-dompdf` 3.1.2 con Dompdf 3.1.6 tras
una simulación Composer sin conflictos. La plantilla reserva espacio para el logo:
no existe un activo institucional separado en el repositorio y no se generó uno.
El XLSX de formatos tampoco está disponible, por lo que la muestra no se declara
aprobada institucionalmente.

La descarga exige lectura autorizada del Servicio y `maintenance.program.view`;
mantiene el alcance temporal del Supervisor. Solo representa snapshots, estados y
eventos existentes. Folio, firmas, actividades ejecutadas, materiales, reporte por
Periodo y almacenamiento oficial quedan fuera de alcance.

## MV-040 — base de actividades operativas — 2026-11-23

Se implementa la estructura técnica propuesta en MV-039: actividad principal, avances diarios y eventos inmutables. La partida de programa permanece opcional; la actividad conserva snapshot, revisión y cantidad de referencia sin modificar planeación. Se usan FKs restrictivas e índices para Servicio, partida, actividad, Periodo y fecha. Los valores técnicos iniciales programmed y pending permiten persistencia, pero no aprueban orígenes, estados ni transiciones. Persisten como pendientes la sobre-ejecución, correcciones, ubicación obligatoria, evidencias, actividades no programadas y reglas de captura por estado de Periodo.

## AUD-002 — periodicidad y continuidad de Periodos — 2026-11-27

**Responsable funcional:** Dirección, mediante la solicitud «AUD-002 — Ajuste mínimo de periodicidad sin ampliar el MVP». **Estatus:** aprobado e implementado. Sustituye únicamente la flexibilidad manual que MV-030 mantenía para `weekly` y `monthly`; `none` no cambia.

- La frecuencia define la duración del corte, no la duración total contractual: semanal son 7 días naturales consecutivos, quincenal 15 y mensual un mes aniversario anclado al inicio del Servicio.
- El primer Periodo inicia exactamente en `MaintenanceService.start_date`; cada siguiente comienza el día posterior al anterior. No se permiten huecos ni solapamientos. La aplicación no genera Periodos: la apertura sigue siendo una operación manual autorizada.
- Con `end_date`, cada corte debe ser completo salvo el último: sólo puede ser parcial si termina exactamente en la fecha final del Servicio. Sin fecha final sólo se admiten ciclos completos.
- Al crear o cambiar fechas/frecuencia de un Servicio, semanal no puede durar inicialmente menos de 7 días ni quincenal menos de 15. La restricción no revalida retrospectivamente Servicios existentes cuando se editen campos ajenos a esas tres propiedades.
- `none` conserva la apertura manual y sus duraciones/huecos actuales, por instrucción expresa de no modificarlo todavía.

**Días 29, 30 y 31:** esta incertidumbre quedó sustituida por la decisión aprobada en AUD-002-A, registrada a continuación.

Impacto: `MaintenancePeriodLifecycle` aplica la secuencia bajo los locks/transacciones existentes; `MaintenanceService` y su formulario Filament impiden el primer ciclo semanal/quincenal insuficiente. No se alteran tablas, migraciones, permisos, actividades, inventario, reportes ni MV-040.

## AUD-002-A — aniversarios mensuales 29–31 — 2026-11-27

**Responsable funcional:** Dirección, mediante la solicitud «AUD-002-A — Corrección puntual de aniversarios mensuales». **Estatus:** aprobado e implementado. Para un Servicio mensual, cada aniversario se calcula desde `MaintenanceService.start_date` original: conserva su día ancla cuando existe y, si el mes destino no lo contiene, usa el último día natural disponible. El siguiente cálculo vuelve a usar la fecha de inicio original, no la fecha ajustada del corte anterior. Cada Periodo termina el día previo al aniversario y el siguiente inicia en ese aniversario, sin huecos ni solapamientos.

Ejemplos comprobados: inicio 29-01-2027 produce 29-01–27-02, 28-02–28-03 y 29-03–28-04; inicio 31-01-2027 produce 31-01–27-02, 28-02–30-03, 31-03–29-04, 30-04–30-05 y 31-05–29-06. En 2028, el inicio 31-01 genera 31-01–28-02 y el siguiente comienza el 29-02. Si existe fecha final, el último corte continúa pudiendo ser parcial sólo cuando termina exactamente en ella.

Impacto limitado: se elimina únicamente el rechazo de anclas 29, 30 y 31 en `MaintenancePeriodLifecycle`. No se modifican Servicio, frecuencias semanal/quincenal/`none`, apertura manual, transacciones, bloqueos, autorizaciones, programas, tablas, migraciones, datos históricos ni MV-040.

## MV-041 — captura mínima de actividades — 2026-11-27

La captura se incorpora como relación de un Servicio, no como módulo global. Sólo admite partidas vigentes de un programa activo del mismo Servicio. La operación transaccional bloquea Servicio, partida y programa, reautoriza `maintenance.activity.create`, copia las referencias y el snapshot del programa, deja la actividad `pending`/`programmed` y registra su evento de creación. No crea avances diarios ni asigna Periodo, evidencias, inventario, reporte, folio, corrección, estados nuevos o actividades no programadas.

### MV-041-R — decisión funcional vigente

La captura diaria es independiente de la administración del Programa: éste es guía prioritaria, no lista cerrada. La corrección posterior deberá permitir una partida programada o un concepto activo de catálogo, resolver el Periodo por Servicio y fecha, y persistir en una sola transacción la actividad lógica necesaria y su avance diario. La restricción actual de partida `planned` y Programa `active` se conserva temporalmente como implementación parcial; queda sustituida como requisito funcional futuro. No se crean programas ficticios ni se modifican partidas por trabajo extraordinario.

## MV-042 — ubicación única de la captura diaria — 2026-11-27

Responsable funcional: usuario responsable del proyecto. Cada captura diaria debe asociarse obligatoriamente con una Vía y su Tramo, o con un Cambio de vía. No se permite la captura general ni sin ubicación. El selector de Vía filtra los Tramos y, al elegir un Tramo, éste es la única referencia persistida: la Vía se usa sólo para filtrar, por lo que no se guardan Vía y Tramo simultáneamente.

La capa de servidor vuelve a validar actividad, estado activo y pertenencia a la Planta para Vía, Tramo y Cambio; rechaza referencias de otra Planta y combinaciones de ubicaciones. La ubicación de una partida programada se precarga, pero el operador puede elegir una ubicación real válida distinta sin alterar la partida ni su snapshot. No se agregan tablas, relaciones múltiples, permisos, inventario, evidencias ni reporte.

## MV-043 — origen y motivo de desviación — 2026-11-30

Responsable funcional: usuario responsable del proyecto. El origen de una actividad se deriva exclusivamente en servidor: una partida vigente del Programa produce `programmed`; sin partida, la actividad es `unprogrammed`. Las actividades no programadas continúan permitidas, pero deben registrar un motivo de desviación no vacío. El motivo se limpia y no se persiste al seleccionar una partida programada; el operador no puede alterar el origen enviado.

Se reutilizan `maintenance_activities.origin`, `maintenance_work_program_item_id` y `deviation_reason` (`TEXT` nullable), por lo que no se agrega migración ni se cambia el snapshot del Programa. El evento de creación conserva el origen y, cuando existe, el motivo; los registros históricos no se modifican. La regla se aplica desde ambos paneles que reutilizan el mismo formulario de captura.

## MV-044 — ejecución de actividades durante varios días — 2026-11-30

Responsable funcional: usuario responsable del proyecto. Una actividad lógica puede recibir avances diarios adicionales sin fusionarse con otra actividad, aunque compartan concepto, ubicación o fecha. La captura inicial sigue creando una actividad, su primer avance y su evento; «Agregar avance» crea exclusivamente otro `maintenance_activity_progresses` y un evento `progress_added`.

La continuación reautoriza la operación sobre el Servicio, bloquea Servicio y actividad, verifica pertenencia y estado `pending`, y resuelve el Periodo abierto de la fecha mediante la lógica existente. Para Supervisores, la fecha debe estar dentro de una asignación activa al Servicio. No se modifican actividad, Programa, snapshots, cantidades planeadas, origen, motivo ni estados. El total mostrado es la suma de cantidades ejecutadas de sus avances; no representa cantidad planeada. No se requieren tablas ni migraciones.

## MV-045 — vínculo histórico de actividad con Programa — 2026-11-30

Responsable funcional: usuario responsable del proyecto. La actividad programada conserva obligatoriamente la partida vigente del mismo Servicio y su snapshot al momento de captura; una actividad sin partida conserva la justificación de desviación ya aprobada. Una partida puede asociarse a varias actividades independientes. Reprogramar o cancelar una partida no reescribe la actividad ni sus avances, y la FK restrictiva conserva el enlace histórico.

El historial de Actividades muestra la partida desde los valores históricos de la actividad (identificador, código y descripción) y «Sin partida programada» cuando corresponde. No consulta los datos reprogramados por fila ni crea un módulo, pantalla, tabla, migración, evento, estado o total nuevo.

## MV-046 — cantidad, estado y obligatoriedad — 2026-12-01

Responsable funcional: usuario responsable del proyecto. La captura diaria registra siempre un avance con cantidad real positiva y de precisión máxima de dos decimales. La pregunta «¿Terminaste este trabajo?» determina en servidor el estado: por defecto `completed`; `in_progress` si continuará otro día. El navegador no controla directamente `status`. La cantidad ejecutada puede diferir de la planeada y no modifica Programa, partida, snapshot, unidad ni cantidad planeada de referencia.

`pending` se conserva para actividades históricas. Una actividad `pending` o `in_progress` puede recibir avances nuevos y elegir su cierre; al confirmar terminación pasa a `completed`, registra `completed_at` y queda sin nuevos avances ni reapertura. «Finalizar actividad» permite cerrar una actividad histórica sin crear cantidad ficticia, sólo cuando su último Periodo permanece abierto. Cada transición se realiza bajo la transacción y bloqueos existentes, y deja un evento inmutable. La finalización operativa no equivale a aprobar un reporte.

No se agregan tablas, migraciones, evidencias, fotografías, revisiones ni aprobaciones. La obligatoriedad de evidencias para una actividad completada queda expresamente para MV-053; no se exige en esta fase.

## MV-047 — persistencia privada de evidencias — 2026-12-01

Responsable funcional: usuario responsable del proyecto. Cada fotografía se registra en `maintenance_activity_evidences`, vinculada de forma obligatoria y restrictiva a una actividad, uno de sus avances y el usuario que la registró. Servicio, Planta, Periodo y fecha se derivan de las relaciones existentes; no se materializan. La aplicación rechaza un avance de otra actividad y rutas que no correspondan al prefijo interno de sus IDs; la base impide referencias inexistentes y que una combinación `(disk, path)` se use por más de una evidencia.

Las evidencias almacenan solamente metadatos y una ruta relativa: `disk`, `path`, nombre original, MIME, bytes, dimensiones opcionales y orden. `MAINTENANCE_EVIDENCE_DISK` selecciona el predeterminado `local`, cuyo root ya es privado; puede configurarse posteriormente como `gcs` sin reinterpretar las filas existentes, porque cada fila conserva su disk real. La ruta se genera en servidor como `maintenance/services/{service_id}/activities/{activity_id}/progress/{progress_id}/{uuid}.{extension}`; no incorpora nombre original, fecha, personas, Planta ni URL pública.

MV-047 no realiza carga, lectura/descarga, autorización de endpoint, conversión, miniaturas, selección de seis fotos, eliminación, sustitución ni obligatoriedad para completar actividades. MV-048 deberá reutilizar `MaintenanceActivityEvidencePath`, autorizar el Servicio mediante la Policy de actividad antes de escribir o leer, validar el archivo real y persistir sólo el disk/ruta devueltos por la estrategia. MV-049 a MV-052 resolverán consulta, procesamiento, selección y entrega autorizada según corresponda; MV-053 decidirá el requisito de evidencia al cierre.

## MV-048 — carga y consulta privada de evidencias — 2026-12-01

Responsable funcional: usuario responsable del proyecto. La acción «Agregar fotografías» se integra al historial existente de Actividades y permite elegir expresamente uno de los avances de la actividad. La carga sólo admite JPEG, PNG o WebP cuyo contenido, MIME, extensión, tamaño y dimensiones sean verificables; el máximo por archivo es 10 MiB mediante `MAINTENANCE_EVIDENCE_MAX_UPLOAD_KILOBYTES`. La ruta, disk, actividad, avance y usuario provienen exclusivamente del servidor.

Cada operación admite una o dos fotografías. Bajo la transacción y bloqueo de Servicio, actividad, avance y Periodo, se vuelven a contar las filas persistidas: el avance admite como máximo dos y la actividad cuatro, sumando todos sus avances. Si cualquier límite, archivo, autorización o escritura falla, se rechaza el lote completo y se eliminan sólo las rutas UUID nuevas de ese intento; no se alteran estados, cantidades, Programa ni avances. No se crea auditoría adicional porque el sistema de eventos existente no contempla una operación de evidencia.

El Servicio debe permanecer operable, el Periodo del avance abierto y el Supervisor debe contar con asignación vigente en la fecha de ejecución del avance. Una actividad completada puede recibir fotografías bajo esas mismas condiciones. «Ver fotografías» lista enlaces a una ruta Laravel autenticada, que vuelve a autorizar la actividad, usa el disk/ruta persistidos y responde sin caché público. No se habilitan borrado, sustitución, WebP de salida, miniaturas, selección de reporte ni evidencia obligatoria; corresponden a MV-049 a MV-053. La comprobación de espera/concurrencia InnoDB queda pendiente de ejecutar contra la instancia MariaDB aislada opt-in, pues SQLite no reproduce `lockForUpdate`.

## MV-049 — orientación y dimensiones de evidencias — 2026-12-01

Responsable funcional: usuario responsable del proyecto. Se conserva el flujo y el disk privado de MV-048. Antes de decodificar una evidencia, la aplicación verifica sus dimensiones reales con `getimagesize`, MIME real con `finfo` y un máximo técnico configurable de **24 000 000 píxeles** (`MAINTENANCE_EVIDENCE_MAX_PIXELS`), para impedir que una imagen pequeña en bytes fuerce una decodificación insegura. No existe resolución mínima de negocio ni se redimensiona.

Para JPEG, cuando EXIF declara orientación válida 2–8, PHP GD aplica la reflexión y/o giro correspondiente, reescribe sólo ese archivo a JPEG con calidad 100 y descarta el EXIF que provocaría una segunda transformación. Se vuelven a leer MIME, bytes, ancho y alto del archivo temporal resultante antes de almacenarlo y persistir sus metadatos. La orientación 1, EXIF ausente o inválido no reescribe la imagen. PNG y WebP permanecen sin recodificación, con su transparencia y contenido originales. Esto requiere las extensiones PHP `exif` y `gd`; si faltan al procesar un JPEG que requiere corrección, la carga se rechaza sin filas ni objetos definitivos.

No se modifican evidencias históricas ni se incorporan conversión sistemática a WebP, escala, compresión, miniaturas, GCS o procesamiento asíncrono: esos cambios continúan en MV-050. Los límites de dos fotografías por avance, cuatro por actividad y 10 MiB de entrada no cambian.

## FIX-MV-048-01 — carga integrada en captura y avances — 2026-12-02

Responsable funcional: usuario responsable del proyecto. «Registrar actividad diaria» y «Agregar avance» incorporan fotografías opcionales en el mismo formulario, sin sustituir «Agregar fotografías» ni «Ver fotografías». Una captura nueva asocia las evidencias exclusivamente con su primer avance recién creado; un avance posterior las asocia exclusivamente con el avance que esa operación devuelve. El navegador no aporta un identificador de avance nuevo.

La operación integrada reutiliza `MaintenanceActivityCapture` y `MaintenanceActivityEvidenceUpload`: la transacción exterior abarca actividad o avance, evento y metadatos de evidencia; el servicio de evidencias conserva su reautorización, bloqueos, validación de contenido, normalización, límites y limpieza de rutas UUID nuevas. Si una fotografía, Storage o la fila de evidencia falla, se revierte la captura o el avance nuevos y se limpian sólo los archivos creados durante ese intento. Las operaciones sin fotografías conservan su contrato existente.

Los límites siguen siendo máximo dos fotografías por avance y cuatro por actividad, también revalidados en servidor bajo bloqueo. La interfaz indica la capacidad de la actividad, limita la selección por avance y deshabilita nuevas cargas integradas cuando ya hay cuatro evidencias, sin bloquear el registro de un avance sin fotografías. No se exige evidencia al completar; esa decisión permanece para MV-053. No se agregan tablas, migraciones, permisos, estados, procesamiento WebP, miniaturas, GCS, eliminación ni sustitución.

## MV-041-S — interfaz operativa de captura diaria para Supervisores — 2026-11-27

La interfaz operativa del Supervisor reutiliza el Resource de Servicios y el
formulario/servicio de captura de MV-041 y MV-042; no crea un panel, ruta de
escritura, modelo ni permiso nuevo. Para un Supervisor sin rol administrativo se
presenta como «Mis servicios» y sólo muestra Servicios activos, de Cliente activo
y con asignación vigente. El Programa se consulta en modo de sólo lectura y la
captura se abre desde el Servicio autorizado.

La acción «Guardar y agregar otra» conserva Servicio, fecha y responsable; limpia
actividad, cantidad, ubicación y observaciones. El listado operativo muestra la
fecha y cantidad del avance, unidad, Vía/Cambio, Tramo, responsable y notas. La
autorización se revalida en servidor mediante las Policies y la misma operación
transaccional existente. Este ajuste complementa la UI de MV-041/MV-042 y no
altera el modelo de datos, el Gantt, Periodos, Programa, inventario, evidencias ni
reportes.

### FIX-MV-041-S — visibilidad histórica — 2026-11-27

«Mis servicios» conserva el scope `visibleTo()` como única restricción de consulta
del Supervisor: permiso y asignación vigente. No filtra por estado del Servicio ni
actividad del Cliente, pues la lectura histórica ya autorizada debe permanecer
disponible. La elegibilidad para registrar actividad se mantiene separada en la
Policy `operate()` y `acceptsNewOperations()`, que exigen Servicio y Cliente
activos. No cambian permisos, Policies, datos ni el formulario de captura.

## MV-041-P — panel operativo independiente para Supervisores — 2026-11-30

Responsable funcional: usuario responsable del proyecto. Se aprueba separar la
interfaz por paneles Filament: `/admin` queda para Administrador y Jefe de
supervisores, y `/supervisor` queda exclusivamente para Supervisor mediante el
guard `web` y los roles Spatie existentes. No se crean permisos, modelos, tablas
ni una segunda autenticación.

El panel Supervisor reutiliza la captura diaria y el formulario existentes; la
autorización de cada Servicio se conserva en `visibleTo()` y las Policies. «Mi
jornada» y «Mis servicios activos» sólo presentan Servicios operables; «Historial
de servicios» conserva la consulta autorizada y no habilita capturas bloqueadas.
El Programa es de solo lectura. El listado de actividades se apila en tarjetas en
móvil y permanece como tabla en escritorio. Esta decisión sustituye únicamente
la navegación operativa de MV-041-S; no altera Periodos, Programa, ubicaciones,
transacciones ni datos históricos.

## MV-050 — WebP y miniaturas privadas — 2026-12-02

Responsable funcional: usuario responsable del proyecto. Después de la normalización EXIF de MV-049, toda evidencia nueva se convierte con GD a WebP: la principal conserva proporción, transparencia cuando aplique y no se amplía; su lado máximo es 1920 px y calidad 82. En la misma operación se genera una miniatura WebP proporcional, sin recorte ni ampliación, de lado máximo 320 px y calidad 75. La calidad y los límites se configuran mediante `MAINTENANCE_EVIDENCE_MAIN_MAX_SIDE`, `MAINTENANCE_EVIDENCE_MAIN_WEBP_QUALITY`, `MAINTENANCE_EVIDENCE_THUMBNAIL_MAX_SIDE` y `MAINTENANCE_EVIDENCE_THUMBNAIL_WEBP_QUALITY`.

La fila incorpora `thumbnail_path` nullable. Para cada evidencia nueva se persisten exclusivamente el WebP principal y la miniatura privada; el original temporal se elimina. El lote mantiene la transacción, bloqueos y compensación existentes: un fallo de conversión, Storage o persistencia revierte el lote y elimina ambas rutas nuevas. Las filas históricas sin miniatura siguen mostrando su enlace principal. La miniatura se sirve sólo por una ruta autenticada que vuelve a autorizar la actividad; no se habilitan GCS, conversión histórica, colas, selección para reporte, eliminación ni sustitución.

## MV-003-A — administración de usuarios y acceso operativo — 2026-11-27

Responsable funcional: usuario responsable del proyecto. El panel único `/admin`
incorpora el Resource `Usuarios`, restringido en servidor al rol Spatie
`Administrador`; no se crea otro panel, rol, permiso individual ni editor de
permisos. Alta y edición permiten exactamente uno de los tres roles existentes:
Administrador, Jefe de supervisores o Supervisor. La contraseña inicial se exige
en el alta, se valida con complejidad y se almacena mediante el cast `hashed`;
no se muestra ni se genera una contraseña compartida.

No se agrega una desactivación de cuenta porque el esquema actual no tiene un
estado de acceso y una bandera sin revocación de sesión sería insuficiente. No hay
eliminación de usuarios en el recurso y no se permite retirar el rol al último
Administrador. El acceso del Supervisor se revoca realmente al perder el rol,
por la comprobación existente de `canAccessPanel()`.

La gestión de Supervisor–Servicio se completa dentro del Resource de Servicios,
en el RelationManager «Supervisores asignados». Administrador y Jefe con permiso
de gestión pueden crear, editar o finalizar filas existentes indicando vigencia;
no pueden borrarlas. Se reutilizan `MaintenanceServiceSupervisor`, sus validaciones
de rol/fechas/histórico y la autorización vigente, sin una segunda relación por
Planta o Cliente.

## MV-051 — preparación de GCS para evidencias — 2026-12-02

Responsable funcional: usuario responsable del proyecto. La integración instalada es `spatie/laravel-google-cloud-storage` 2.4.1 sobre `league/flysystem-google-cloud-storage` 3.34.0. El disk `gcs` existente usa `League\\Flysystem\\GoogleCloudStorage\\UniformBucketLevelAccessVisibility`; el proveedor Spatie convierte `visibility_handler` a `visibilityHandler`, por lo que la configuración actual es compatible con esta versión. El handler no aplica ACL por objeto, adecuado para buckets con Uniform bucket-level access; el acceso debe administrarse mediante IAM del bucket.

`MAINTENANCE_EVIDENCE_DISK` permanece en `local` por defecto y puede seleccionarse explícitamente como `gcs`. Para GCS se requiere `GOOGLE_CLOUD_STORAGE_BUCKET`; `GOOGLE_CLOUD_PROJECT_ID` y `GOOGLE_CLOUD_KEY_FILE` son opcionales cuando Application Default Credentials o identidad administrada resuelven la autenticación. Cada evidencia conserva su `disk`, `path` y `thumbnail_path`; no se trasladan ni reinterpretan las rutas locales históricas. Principal y miniatura se escriben en el mismo disk registrado, y las rutas autenticadas continúan leyendo ese disk, sin URL pública ni firmada.

La identidad de la aplicación necesita, restringida al bucket de evidencias y al prefijo autorizado, `storage.objects.create`, `storage.objects.get` y `storage.objects.delete`; `storage.objects.list` sólo si se requiere listar o consultar metadatos mediante el proveedor. No se otorgan permisos para modificar IAM, buckets ni ACL. Una comprobación real posterior, con autorización y bucket de prueba aislado, deberá inicializar el disk, escribir un objeto bajo un prefijo exclusivo, leerlo, verificar su existencia y eliminar únicamente ese objeto; no forma parte de las pruebas ordinarias ni de esta actividad. El disk `gcs` sigue siendo el mismo que usan los croquis: no se modificaron su bucket, sus registros ni su configuración funcional.

## MV-053 — evidencia para completar actividad — descartada — 2026-12-02

Responsable funcional: usuario responsable del proyecto. MV-053 queda descartada
por decisión de negocio; las fotografías son opcionales. Una actividad puede
completarse y un avance puede registrarse sin fotografías. Se conservan los límites
existentes de máximo dos fotografías por avance y cuatro por actividad. Esta decisión
sustituye las referencias anteriores que dejaban la obligatoriedad para MV-053 y no
autoriza cambios de estados, transiciones, evidencias existentes ni validaciones
indirectas que exijan fotografías.

## MV-054 — modelo de hallazgos — 2026-12-02

Responsable funcional: usuario responsable del proyecto. Se aprueba
`MaintenanceFinding` / `maintenance_findings` como registro histórico mínimo de
una condición detectada: Servicio, Periodo, fecha `detected_at`, descripción y
usuario `created_by`. `detected_at` es el día real de detección y es independiente
de `created_at`, que conserva la captura del sistema. Conforme a RN-003, el
Periodo es obligatorio, debe ser del mismo Servicio y contener la fecha detectada;
no se infiere ni abre un Periodo.

La ubicación específica no es obligatoria hasta que se apruebe la regla funcional
para todos los hallazgos. Si se registra, sólo admite Vía más Tramo de la Planta
del Servicio, o Cambio de vía de esa Planta, nunca ambas alternativas. La decisión
pendiente es si la futura captura deberá exigir ubicación y qué tratamiento tendrá
la detección retrospectiva cuando el Periodo ya esté cerrado; MV-054 no bloquea
esa captura ni crea estados, prioridad, severidad, atención, fotografías,
actividades correctivas, inventario, Programa, permisos o interfaz.

## MV-055 — formulario básico de hallazgos — 2026-12-02

Responsable funcional: usuario responsable del proyecto. La captura y consulta se
integran como la relación **Hallazgos** dentro del Servicio de mantenimiento en
los paneles `/admin` y `/supervisor`; no se crea un recurso ni navegación global
adicional. Administrador, Jefe de supervisores y Supervisor usan el mismo
formulario desde un Servicio autorizado. Para Supervisor, la asignación vigente
del Servicio y la fecha de detección se verifican nuevamente en servidor.

El Servicio se deriva del contexto autorizado y `created_by` del usuario
autenticado; ninguno se toma del navegador. El Periodo debe ser abierto, del
Servicio y contener `detected_at`. Como todavía no existe una aprobación para
capturas retrospectivas, se bloquean provisionalmente los Periodos cerrados. La
fecha futura también se rechaza de forma conservadora; `created_at` sigue siendo
el instante de captura y no sustituye la fecha detectada.

La ubicación continúa siendo opcional: puede omitirse, ser Vía más Tramo activos
de la Planta del Servicio, o Cambio activo de esa Planta, sin combinar opciones.
La consulta se limita al Servicio actual, ordena por fecha de detección e id
descendentes, y permite sólo detalle. No hay edición, eliminación, estados,
prioridad, seguimiento, actividades correctivas ni fotografías de hallazgos.

## MV-056 — fotografías de hallazgos — 2026-12-07

Las fotografías de hallazgos son opcionales. Se aprueba un límite operativo
provisional configurable de dos por hallazgo, independiente de los límites de
actividades. Cada imagen se valida, normaliza y optimiza con el flujo WebP y
miniatura privada existente; se conserva el disk y nunca se generan URLs públicas.

La carga inicial y posterior se autorizan en servidor contra el Servicio y el
hallazgo. Se bloquea de forma provisional el adjunto en Periodos cerrados, igual
que la captura MV-055, hasta definir capturas retrospectivas. La lectura histórica
requiere sólo autorización de consulta del hallazgo, no las condiciones actuales
de escritura. No hay eliminación, edición, estados, seguimiento ni fotografías
obligatorias.

## MV-079 — atención mínima de hallazgos — 2026-12-28

Responsable funcional: responsable del proyecto; referencia: solicitud MV-079 y
RN-018/RN-019. Se incorpora una acción de atención única y no reversible desde
el Servicio autorizado. La fecha de detección, Periodo original, descripción,
capturista y fotografías permanecen intactos. Se registra el instante de atención
en `resolved_at` y el actor en `resolved_by`; ambos son nulos hasta que se registre
la atención. La acción requiere el permiso existente de captura, Servicio
operable, asignación vigente para Supervisor y un único Periodo abierto para la
fecha actual. No se crean permisos ni aprobaciones de hallazgos.

Un hallazgo con campos nulos se muestra como «Sin atención registrada»: en filas
anteriores a MV-079 esto no demuestra que permaneciera pendiente históricamente.
La migración no reconstruye ni modifica la historia anterior. Se consulta por
Servicio y permanece visible en cortes posteriores sin duplicarse. Para MV-080,
los detectados se identifican por su Periodo original; las atenciones registradas
por el instante `resolved_at` y las fechas del Periodo. No hay FK al Periodo de
atención ni historial previo de reaperturas o correcciones, por lo que ese cruce
depende de límites de Periodo fiables y no permite reconstruir estados anteriores
a esta funcionalidad. La migración aditiva requiere aplicación autorizada; su
reversión eliminaría las fechas y responsables de atención que se hubieran guardado.

## AUD-INVENTARIO-01 — inventario independiente por Servicio — 2026-12-09

Responsable funcional: responsable del proyecto. RN-INV-001 reemplaza para el
inventario operativo/documental la propuesta anterior de saldo único por Planta:
cada `MaintenanceService` tendrá levantamiento inicial, saldo y movimientos
propios. La Planta continúa como contexto físico derivable del Servicio y
`plant_materials` conserva exclusivamente la habilitación local; no es una tabla
de existencias. Un Servicio nuevo no copia el cierre de otro, aunque pertenezca a
la misma Planta, y puede comenzar con cero o materiales distintos.

RN-INV-002 aprueba continuidad solamente entre Periodos consecutivos del mismo
Servicio: el final aprobado del Periodo anterior es el inicial del siguiente. No
se recalculan ni reescriben cortes aprobados o cerrados. AUD-INVENTARIO-01
propuso originalmente snapshot por Reporte; FIX-AUD-INVENTARIO-01 lo sustituye
como recomendación por un único snapshot por Periodo que consume el Reporte, sin
crear esquema en estas actividades. La separación final de `MaintenancePeriod` y
`MaintenanceReport`, permisos de levantamiento, precisión, concurrencia y
materiales deshabilitados quedan pendientes antes de migraciones. Ver
`auditoria-modelo-inventarios-por-servicio.md`.

## FIX-AUD-INVENTARIO-01 — resolución estructural previa a MV-063 — 2026-12-09

**Estatus: recomendación documental pendiente de aprobación; no autoriza esquema.**
Para eliminar la dependencia MV-073/MV-080, se recomienda un snapshot único por
Periodo (`maintenance_period_inventories` y líneas), diseñado en MV-073,
materializado/encadenado en MV-074 y consumido por el Reporte futuro de MV-080;
se descarta duplicar líneas bajo `maintenance_reports`. La continuidad no depende
de que la tabla Reporte ya exista.

La materialización inicial propuesta por MV-064 es transaccional e idempotente:
cada línea de la revisión aprobada origina como máximo un movimiento `initial`
con `source_lifting_line_id` único y un balance por Servicio/Material. `initial`
establece el saldo y alimenta la columna Inicial, nunca Entradas. El valor cero
permanece como línea y movimiento de tipo initial de cantidad cero. Fallo
transaccional revierte el lote; un reintento procesa el lote completo. Si ya hubo
movimientos ordinarios en el primer Periodo, no se retrofecha el inventario: se
bloquea y requiere conciliación auditada.

Se recomienda reutilizar `MaintenancePeriod.status`, `submitted_at`, `approved_at`
y `closed_at` como fuente única del ciclo de corte. El Reporte no repetiría estado
ni hitos; `MaintenancePeriodLifecycle::close()` conservaría el requisito de
estado `approved`. Antes de implementarlo debe confirmarse que no se requiere
aprobación editorial separada y aprobar una bitácora única de transiciones del
Periodo en MV-087 para actores, fechas y motivos. Las columnas actuales no se
eliminan ni modifican en esta decisión.

Las líneas de levantamiento se proponen versionadas por `(levantamiento, revisión,
material)`: cada envío congela líneas y snapshots, devolución crea la siguiente
revisión editable copiando la anterior, y la aprobación identifica la revisión
exacta en el evento. Un lock y comparación de revisión rechazarían escrituras
concurrentes obsoletas; el supuesto de un único borrador inicial por Servicio
requiere confirmación.

Quedan pendientes de aprobación: frontera Periodo/Reporte, snapshot de corte,
idempotencia/excepción de initial cero y manejo de corte ya movido, versionado y
concurrencia de levantamientos, actoría durable, y las decisiones de inventario
enumeradas en la auditoría consolidada. No comenzar MV-063 ni migraciones hasta
resolver los puntos bloqueantes.

## CIERRE-INVENTARIO-01 — selección editorial y verificación previa a MV-063 — 2026-12-09

Responsable: usuario responsable del proyecto. Referencia: solicitud adjunta
«KP GROUP — CIERRE-INVENTARIO-01», reglas consolidadas, selección editorial y
bloqueos de MV-063. Estatus: las aclaraciones funcionales siguientes están
aprobadas; diseños de esquema y workflow expresamente marcados como propuesta
requieren confirmación. Alcance: documentación solamente; sin código, migraciones,
permisos ni datos.

### Decisiones funcionales aprobadas

- RN-INV-001: saldo operativo/documental por Servicio/Material, con N y R
  separados. La Planta se deriva del Servicio. `plant_materials` sigue siendo
  habilitación local, no existencias. No se copia ni transfiere inventario entre
  Servicios, aunque compartan Planta.
- RN-INV-002: el final aprobado de un Periodo es el inicial del siguiente Periodo
  consecutivo del mismo Servicio. No se modifica el histórico aprobado.
- Aclaración RN-021/RN-022: Esteban elige qué actividades ejecutadas aparecen en
  el Reporte del cliente. Puede seleccionar cero, algunas o todas y ordenar la
  selección. Las excluidas permanecen en operación e historial; la selección no
  elimina ni modifica actividad, avance, estado, evidencia, cantidad, movimientos
  o saldos. Todos los movimientos válidos del Periodo integran su corte de
  inventario, independientemente de si la actividad relacionada aparece en el
  PDF. Esto no aprueba interfaz ni esquema de selección.
- RN-023/RN-024 y RC-022 se conservan: un Reporte por Periodo y el PDF oficial
  después de aprobación de Esteban.

### Modelo conceptual de selección (propuesta)

La inspección confirma que `MaintenanceActivity` pertenece a un Servicio,
mientras cada `MaintenanceActivityProgress` identifica su Periodo. Una actividad
puede tener avances en más de un Periodo. Para mantener el corte exacto se propone
persistir la selección de avances del Periodo del Reporte, con orden y snapshots
suficientes para reproducir el contenido aprobado; la presentación puede agrupar
renglones por actividad. No seleccionar solo el ID de actividad para luego
expandir todo su historial ni duplicar/alterar la evidencia fuente. Los hallazgos
seleccionados deben pertenecer al Servicio; MV-080 contempla también hallazgos
anteriores pendientes y atenciones durante el Periodo del Reporte.

RC-022 fundamenta la relación 1:1 Reporte–Periodo. La propuesta FIX-AUD de usar
`MaintenancePeriod.status` como única aprobación del Reporte fue aprobada como
diseño en MV-080; la transición y el artefacto permanecen sin implementar.
Cualquiera que sea el diseño aprobado, la aprobación debe congelar selección
editorial, corte de inventario y entradas necesarias para reproducir el PDF; actor,
fecha y acción de la primera aprobación deben registrarse junto con la primera
implementación de esa transición, no aplazarse a MV-087. Un PDF aprobado será
inmutable.

### MV-063 — persistencia base de movimientos auditables — 2026-12-10

Se implementan `service_material_balances` (único por Servicio/Material) e
`inventory_movements` ligados a ese saldo y a un Periodo. Se usa `DECIMAL(14,3)`
para magnitudes y saldos, sin cálculo con floats; las cantidades no admiten
negativos. Los tipos son `initial`, `entry`, `exit`, `adjustment_in` y
`adjustment_out`: el signo se deriva del tipo, no se guarda como cantidad
firmada. Los ajustes requieren motivo. N y R siguen siendo materiales distintos.

Las filas de movimiento son inmutables por el modelo, sin `updated_at`; las FKs
son restrictivas. El modelo verifica que saldo, Periodo y actividad opcional
pertenezcan al mismo Servicio y que el saldo anterior/posterior corresponda al
tipo y cantidad. Esta consistencia entre Servicios no es una FK compuesta y las
escrituras SQL/Query Builder directas no invocan esas validaciones. La BD
implementa DECIMAL unsigned; la comprobación específica MariaDB requiere una
instancia de pruebas aislada.

La estructura no crea líneas de levantamiento ni incluye todavía
`source_lifting_line_id`; se añadirá con FK en MV-064 cuando exista su tabla.
No se implementan procesos de captura, aprobación, inicialización, actualización
automática del balance, permisos ni interfaces, y no se aplicó la migración a
MariaDB operativa. Esta decisión sustituye para la persistencia base las dudas
de precisión y catálogo de tipos registradas en el cierre previo; no resuelve
pendientes de flujos posteriores ni autoriza implementarlos.

### MV-064-A — captura y envío del levantamiento inicial — 2026-12-10

Se implementa un levantamiento inicial único por Servicio con revisión 1; las
líneas guardadas en borrador son editables y cada envío congela la revisión con
snapshots de catálogo y un evento `submitted`. Un permiso nuevo y específico,
`maintenance.inventory.lifting.capture`, se asigna sólo al rol Supervisor. Los
permisos existentes `maintenance.inventory.view` y
`maintenance.inventory.move` no autorizan escritura de un conteo físico: el
primero es de consulta y el segundo corresponde a movimientos, mientras que
`maintenance.inventory.adjust` no aplica a esta captura. La Policy de Servicio,
la asignación vigente y el estado activo del Servicio, Planta y Cliente se
revalidan en servidor en cada escritura.

Las cantidades usan `DECIMAL(14,3)`, permiten cero y se validan con aritmética
decimal exacta; el catálogo global activo se consulta sin exigir habilitación en
`plant_materials`. El borrador y su envío no crean movimientos, balances ni
habilitaciones. Un contador técnico de borrador distingue ediciones concurrentes
dentro de una misma revisión, separado del número de revisión funcional. La
aprobación, devolución y materialización inicial permanecen fuera de MV-064-A.

### FIX-MV-064-A-02 — consolidación de partidas repetidas — 2026-12-11

El formulario puede contener varias partidas del mismo material cuando el conteo
se toma en lugares distintos. Antes de persistir, el dominio consolida el estado
completo recibido agrupando por `material_id` y sumando con `BigDecimal` en escala
3; no suma el payload sobre el total previamente guardado. El total consolidado
debe caber en `DECIMAL(14,3)`. N y R siguen separados por sus identidades de
Material. Las observaciones no vacías se conservan en orden de captura, unidas
por salto de línea dentro de la observación consolidada; no se infieren ni crean
ubicaciones. La restricción única existente permanece vigente.

### MV-064-B — revisión, devolución y aprobación — 2026-12-11

El flujo usa los estados `draft → submitted → approved` y
`submitted → changes_requested → draft` con incremento de revisión. Cada envío,
devolución, reapertura y aprobación registra un evento inmutable por actor y fecha;
`revision_opened` identifica el actor que inició la revisión siguiente. La
restricción única `(inventory_lifting_id, revision, event)` es suficiente: no se
modifica el esquema ni se crea migración.

`InventoryLiftingReview` es la frontera para consultar, devolver, reabrir y
aprobar. Revalida rol, permiso y Policy del Servicio en servidor, bloquea Servicio
y levantamiento dentro de una transacción y exige la revisión vigente. Sólo
Administrador y Jefe de supervisores reciben `maintenance.inventory.lifting.review`,
`maintenance.inventory.lifting.request-changes` y
`maintenance.inventory.lifting.approve`; Supervisor conserva exclusivamente su
permiso de captura. La devolución requiere motivo no vacío. La revisión enviada
permanece congelada; se copian sus cantidades y snapshots a una revisión nueva,
que el Supervisor edita y reenvía con el mecanismo de concurrencia ya existente.

La aprobación valida líneas y snapshots completos y cambia el estado sin crear
movimientos, saldos, habilitaciones ni snapshots de Periodo. La materialización
contable continúa reservada para MV-064-C. Las pruebas SQLite no sustituyen una
comprobación de bloqueos concurrentes sobre MariaDB aislada.

### MV-064-C — materialización idempotente del inventario inicial — 2026-12-14

La aprobación y la aplicación contable son acciones separadas. Se agrega el
permiso `maintenance.inventory.lifting.materialize`, exclusivo de Administrador
y Jefe de supervisores; aprobar no concede implícitamente permiso de escritura
contable. La acción vive en la página administrativa existente y reautoriza actor,
permiso y Policy del Servicio en el servidor.

Se añade `inventory_movements.inventory_lifting_line_id` nullable, FK restrictiva
a `inventory_lifting_lines` y unique. Cada movimiento `initial` debe vincular una
línea de la revisión vigente aprobada, del mismo Servicio y Material y con la
misma cantidad. La clave física hace durable la unicidad por línea sin afectar
movimientos históricos; los demás tipos no llevan esa referencia. La operación
selecciona el primer Periodo del Servicio, exige que esté abierto y comience con
el Servicio; no crea cortes. Inserta un balance
inicial en cero, un movimiento por línea y el saldo final exacto `DECIMAL(14,3)`
en una transacción con locks. N/R conservan identidades de Material distintas y
el saldo es siempre por Servicio/Material.

La repetición devuelve el estado aplicado sin duplicar; cualquier balance o
movimiento preexistente incompatible bloquea el lote sin sobrescribir datos. La
integridad de Servicio, revisión y cantidades también se valida en la aplicación:
no equivale a una FK compuesta, por lo que consumidores futuros deben usar esta
frontera transaccional y no asumir que Eloquent sustituye restricciones físicas
de MariaDB. La concurrencia MariaDB aislada y la validación manual quedan pendientes.

### MV-065 — entradas operativas de inventario — 2026-12-14

Responsable: usuario responsable del proyecto. La entrada operativa se registra
por Servicio/Material, sólo después de confirmar la materialización completa de
la revisión inicial aprobada. No modifica líneas ni cantidades aprobadas. El
Material debe seguir activo globalmente y habilitado localmente en la Planta del
Servicio; N y R son identidades separadas. Sólo se permite cantidad positiva de
hasta tres decimales y el saldo resultante debe caber en `DECIMAL(14,3)`.

La fecha efectiva debe corresponder a exactamente un Periodo `open` ya existente
del Servicio. No se elige Periodo manualmente y no se crean, abren, cierran ni
modifican cortes. Se reutiliza `maintenance.inventory.move` junto con `operate()`
y las reglas de visibilidad/asignación; no se crean permisos. El movimiento
`entry` y la actualización del saldo son una sola transacción, y el movimiento
conserva actor, fecha, observaciones, Periodo, saldo previo/posterior e
`inventory_lifting_line_id = NULL`.

La acción de Filament está en el detalle de Servicio para los paneles existentes;
el historial correspondiente es de consulta y no implementa un Kardex. La
petición en curso se bloquea en el formulario, pero no hay clave persistente de
idempotencia en el esquema: una segunda solicitud nueva se considera una nueva
entrada válida y esa protección se deja pendiente para MV-067, sin prometer
deduplicación entre solicitudes.

La lectura de filas y las relaciones entre líneas aprobadas, saldo y movimiento
se validan en aplicación; las FKs individuales no forman una FK compuesta. Las
operaciones futuras deben conservar estas validaciones y no asumir que Eloquent
equivale a restricciones físicas de MariaDB. No se añadió migración ni se tocó
la base operativa.

### MV-066 — salidas operativas ligadas a actividad — 2026-12-15

Cada salida documenta consumo real como movimiento `exit` con cantidad positiva,
actividad obligatoria del mismo Servicio, saldo y Periodo existentes, actor y fecha
efectiva; el tipo determina la resta. Sólo se permite asociar actividades
`pending` o `in_progress` sin cancelación. Una actividad completada no se reabre
ni admite una nueva salida; esta regla sigue la elegibilidad de operaciones nuevas
del ciclo de captura de avances. Registrar material no modifica la actividad, sus
avances, Programa ni evidencias.

`InventoryExitRegistration` reutiliza `maintenance.inventory.move` y la Policy
`operate()`, exige asignación vigente al Supervisor, infraestructura activa,
Material global activo y habilitado por la Planta del Servicio, saldo suficiente
y Periodo `open` existente que corresponda a la fecha. No crea Periodos, saldos ni
habilitaciones. Movimiento y descuento son atómicos, con bloqueos de Servicio,
actividad, catálogo, Periodo y saldo; `BigDecimal` conserva precisión exacta a tres
decimales y las salidas no pueden dejar saldo negativo. Se comparte con MV-065 la
verificación completa del inventario inicial mediante
`InventoryInitialMaterializationGuard`.

El historial del Relation Manager es inmutable y el único botón de registro está
en su encabezado en `/admin` y `/supervisor`. No se modifica el esquema ni se
crean permisos. SQLite aislada verifica flujos y rollback; los bloqueos y el
comportamiento físico de `DECIMAL(14,3)` todavía requieren una MariaDB aislada.
Idempotencia de solicitudes y protección general de movimientos permanecen en
MV-067; las restricciones generales contra negativos, en MV-068.

### Dependencias, cronograma y bloqueos reales

Se conservaron IDs, fechas y duraciones del Gantt. Al 2026-12-09 las fechas
programadas de MV-063 (07/12), MV-064 (07/12) y MV-065 (08/12) ya transcurrieron
y continúan `Por iniciar`: hay desfase comprobable, pero no estimación autorizada
para recalcular fecha final. No se cambia Gantt ni se declara recuperado el plan.

Se proponen subactividades técnicas sin IDs oficiales para MV-064: 064-A estructura
versionada del levantamiento antes de la FK de origen; 064-B revisión, devolución
y aprobación; 064-C materialización inicial atómica e idempotente. La dependencia
es concreta: `inventory_movements.source_lifting_line_id` no puede tener FK antes
de existir la tabla de líneas del levantamiento. Por ello 064-A debe preceder la
migración que cree esa FK, aunque MV-063 mantenga su lugar como diseño previo.
Esta secuencia debe resolverse antes de migrar; las subactividades no cambian
fechas ni autorizan su ejecución.

MV-063 puede documentarse conceptualmente, pero su esquema no está listo para
migrar. Bloquean el diseño físico: precisión/unidad/redondeo de cantidades;
catálogo cerrado y efecto contable/signo por tipo de movimiento, especialmente
ajustes; la dependencia FK anterior; y la inicialización ante movimientos
ordinarios preexistentes y el caso initial cero. Custodia cuando coinciden dos
Servicios en una Planta y exigencia de habilitación local bloquean reglas de
operación/autorización de MV-064…072. Pendientes editoriales y de aprobación
Periodo/Reporte bloquean MV-080/081+, no MV-063 por sí mismos.

La actualización consolidada se refleja en `.ai/rules/kpgroup-domain.md` y en
las secciones afectadas de reglas, arquitectura, modelo y estado. El detalle y la
clasificación completa constan en `docs/auditoria-modelo-inventarios-por-servicio.md`.

## MV-067 — control concurrente del inventario (2026-12-16)

Se conserva el bloqueo de fila del Servicio como punto de serialización para sus
operaciones de inventario y el bloqueo del saldo antes de leer/modificar cantidades.
Las operaciones por varios materiales deben ordenar sus bloqueos por `material_id`;
la materialización conserva el índice único de `inventory_lifting_line_id` y no
requiere una migración adicional. Laravel reintenta hasta tres veces transacciones
SQL de materialización, entrada, salida y captura sin archivos; al agotarse el
intento, el operador recibe un mensaje de conflicto transitorio y la transacción
revierte. La transacción con fotos no se reintenta como unidad porque interviene
almacenamiento externo.

Idempotencia: sólo el inventario inicial está protegido como una misma aplicación
por Servicio y línea aprobada. Entradas y salidas no contienen clave de operación;
repetir una petición produce otro movimiento, sin heurísticas por cantidad, fecha
o material. Agregar idempotencia persistente exige un identificador estable en el
contrato de cada formulario/solicitud y una restricción de esquema; no se incorpora
en MV-067 sin decisión funcional específica. La concurrencia row-lock debe probarse
en MariaDB/InnoDB aislada; la falta de esa instancia deja la prueba de motor pendiente.

## MV-068 — impedir saldos negativos (2026-12-16)

No se requiere cambio de esquema: las columnas de saldo y los tres valores de saldo
del movimiento son `DECIMAL(14,3) UNSIGNED`. Se conservan las validaciones Eloquent
de `ServiceMaterialBalance` e `InventoryMovement`, que rechazan negativos y
desbordamientos con aritmética `BigDecimal`. `InventoryExitRegistration` lee el
saldo bajo los bloqueos de MV-067 y permite consumirlo exactamente hasta `0.000`,
pero rechaza cualquier exceso antes de escribir; movimiento y saldo pertenecen a
la misma transacción. `MaintenanceActivityCapture` delega todos los consumos en
esa operación, por lo que un material insuficiente revierte el conjunto de la
captura.

Las columnas `UNSIGNED` y rechazos de SQL directo deben probarse en MariaDB aislada;
la inspección del esquema físico no sustituye esa prueba. La conexión operativa sólo
se consultó para `migrate:status`/metadatos, sin migrar ni modificar datos. La suite
SQLite comprueba contratos de modelo y dominio, no restricciones físicas del motor.

## MV-069 — ajustes autorizados de inventario (2026-12-17)

Referencia: solicitud «K&P GROUP — MV-069 — Implementar ajustes autorizados de
inventario», apartados 4–9. Sólo Administrador y Jefe de supervisores con el
permiso existente `maintenance.inventory.adjust` pueden registrar incrementos o
disminuciones; Supervisor no opera ajustes. Cada ajuste exige motivo no vacío,
material activo y habilitado en la Planta, saldo preexistente derivado del
inventario inicial aplicado, Servicio/Planta/Cliente activos y fecha dentro de un
Periodo abierto existente. La fecha resuelve el Periodo automáticamente. Se
actualiza exclusivamente el saldo del Servicio/Material mediante `BigDecimal`,
bajo transacción y bloqueo del Servicio/saldo de MV-067; `adjustment_out` no puede
dejar saldo negativo y puede terminar en cero. El movimiento conserva cantidad
positiva, tipo, actor, fecha, Periodo, motivo y saldos anterior/posterior; no se
vincula artificialmente a actividad y no se modifica ni elimina historial.

No se agrega clave de idempotencia persistente porque el esquema no define un
identificador estable de solicitud; dos ajustes con mismos datos pueden ser
operaciones legítimas y se conservan como movimientos distintos. La interfaz
Filament evita envíos duplicados mientras la petición Livewire procesa, pero un
reenvío posterior requiere una nueva evaluación del operador. No se modifica el
esquema ni los permisos existentes.

## MV-070 — recobro explícito dentro de captura (2026-12-17)

Referencia: solicitud «K&P GROUP — MV-070», reglas RN-MV070-01…12. Se aprueba
registrar consumos N y recobros R como listas opcionales de cada captura diaria o
avance. Consumo conserva `exit`; recobro usa `entry` ligado a la misma actividad,
con la fecha, Periodo, actor y observaciones de esa captura. Los dos servicios de
dominio existentes actualizan saldos independientes por Servicio/material, con
`BigDecimal`, bloqueos y transacción coordinadora de captura; no hay conversión,
igualdad ni correspondencia automática N/R.

Reglas vigentes de habilitación se conservan: el material debe estar activo y
habilitado en la Planta. MV-070 no lo habilita automáticamente; si falta la
habilitación, el formulario informa que se requiere el proceso autorizado. De
igual modo, las entradas generales MV-065 requieren saldo existente del Servicio,
incluido el caso de saldo cero.

La ampliación de `InventoryEntryRegistration::register()` agrega `activityId`
opcional al final para mantener compatibles los llamados generales MV-065.
Movimientos históricos continúan inmutables y aparecen en consulta de avances;
ninguna partida histórica se vuelve a contabilizar. No se crea esquema, permiso,
flujo de aprobación ni automatización adicional.

### FIX-MV-070-01 — primera entrada de recobro sin saldo previo (2026-12-17)

Se permite que un recobro R ligado a una actividad cree, dentro de la transacción
existente, la fila de saldo Servicio/Material en `0.000` cuando el material está
activo, habilitado para la Planta y el inventario inicial aprobado ya está
materializado. La entrada crea únicamente un movimiento `entry`; no genera un
`initial` ficticio ni cambia el levantamiento, sus líneas, eventos o movimientos
iniciales. Las entradas generales MV-065 conservan el requisito de una fila de
saldo existente y siguen admitiendo N/R conforme a sus reglas.

El bloqueo de la fila del Servicio serializa la creación; el índice único
Servicio/Material sigue siendo la garantía física contra duplicados y
`firstOrCreate` recupera la fila concurrente existente antes de bloquearla y
aplicar el incremento exacto. La validación del inventario inicial comprueba cada
línea y movimiento inicial aprobado sin prohibir saldos operativos adicionales
creados posteriormente por recobros. Materiales R no habilitados se rechazan sin
escrituras y deben habilitarse desde la administración existente.

## MV-071 — instalación de material faltante (2026-12-18)

Referencia: solicitud «K&P GROUP — MV-071», RN-012 y RN-MV071-01…10. No se crea
un tipo de actividad, movimiento, pantalla ni modelo adicional: instalar un
componente faltante se captura en «Registrar actividad diaria» o «Agregar
avance», usando conceptos existentes, `materials_used` y dejando opcionalmente
vacía la lista `materials_recovered`. Cada material utilizado genera únicamente
una salida `exit`; aplica tanto a N como a R si está activo, habilitado y tiene
saldo suficiente. La etiqueta R del material consumido no representa un recobro.

La sustitución MV-070 puede registrar además un `entry` R cuando existe una pieza
retirada reutilizable; recepción MV-065 registra entradas generales conforme a
sus reglas, y ajuste MV-069 es una corrección autorizada separada. Las salidas
conservan las fronteras, transacción, bloqueos, Periodo, actividad, actor y
protección contra saldo negativo de MV-066…068. La prueba
`test_missing_component_installation_records_only_material_exits_when_recovery_is_empty`
acredita consumo N/R y ausencia de entradas. No se infieren faltantes desde el
nombre del concepto ni se habilitan materiales automáticamente.

## MV-072 — materiales activos sin habilitación operativa por Planta — 2026-12-18

Referencia: decisión funcional aprobada en la solicitud MV-072. Durante la fase
operativa actual no se exige `plant_materials.is_enabled` para entradas, salidas,
consumos, recobros ni ajustes; la elegibilidad parte de materiales existentes y
activos del catálogo global. Esta decisión reemplaza para operaciones actuales
la política anterior de habilitación obligatoria registrada en MV-061, MV-065,
MV-066, MV-069 y MV-070. No cambia la estructura, las relaciones ni los datos
históricos de `plant_materials`, que permanecen disponibles para administración
y eventuales restricciones futuras. No se ejecuta sincronización ni conversión
retroactiva.

Una recepción general N/R puede crear el primer saldo Servicio/Material en
`0.000` y el movimiento `entry`, sólo después de verificar que el inventario
inicial aprobado está completamente materializado, dentro de la transacción
existente. El recobro ligado a actividad sigue admitiendo sólo materiales R y
su primer saldo desde cero; productos N como recobro se rechazan. Consumos N/R
requieren saldo existente y suficiente; los ajustes requieren saldo existente
y conservan `maintenance.inventory.adjust` y acceso exclusivo de Administrador/
Jefe de supervisores. No se modifica la materialización inicial ni se crea un
movimiento `initial` adicional.

Se conservan controles de material global activo, Servicio/Planta/Cliente,
asignaciones, autorización de servidor, Periodo abierto, bloqueo del Servicio,
transacción, precisión decimal, auditoría, independencia Servicio/Material,
inmutabilidad y no-negativos. Las interfaces de selección siguen filtrando por
actividad global y por las condiciones propias de cada operación (saldo para
salidas/ajustes y tipo R para recobros); sólo se elimina el filtro operativo de
habilitación local. La habilitación automática histórica al aprobar inventarios
se conserva por compatibilidad, pero deja de ser requisito para nuevos
movimientos.

## MV-073 — diseño del inventario del corte por Periodo — 2026-12-18

Referencia: solicitud «K&P GROUP — MV-073 — Diseñar inventario del corte por
Periodo». Responsable: usuario responsable del proyecto. Alcance: diseño y
validación técnica únicamente. No se implementan tablas, modelos, consultas,
transiciones de Periodo, pantallas ni cierres.

### Fuente de datos y contrato matemático

El corte tiene identidad `(maintenance_period_id, material_id)`; el Periodo
determina el Servicio y no se mezcla inventario entre Servicios aunque compartan
Planta. El conjunto de materiales es la unión de líneas del snapshot anterior
(cuando existe), movimientos `initial` del primer Periodo y materiales con
movimientos válidos asociados al Periodo calculado. No se limita al levantamiento
inicial ni a `plant_materials`. Se preservan líneas de saldo inicial sin
movimientos y líneas con movimientos que terminen en cero.

En el primer Periodo, `initial` asociado al Periodo es la existencia inicial, no
una entrada ordinaria. Para Periodos posteriores, la inicial es el
`final_quantity` del snapshot definitivo inmediatamente anterior del mismo
Servicio. Si falta la línea anterior, la apertura es `0.000`; un corte posterior
no se calcula como definitivo si falta el snapshot previo o la continuidad es
inconsistente. Un material nuevo durante cualquier Periodo inicia en `0.000`.
No se reconstruyen cortes anteriores desde `service_material_balances`, que es
el saldo actual y puede incluir movimientos posteriores.

Se agrupan por `service_material_balance.material_id` y tipo, sin deduplicar por
código, actor, actividad o cantidad:

| Componente | Tipos incluidos | Efecto |
|---|---|---:|
| Inicial | `initial` sólo para primer Periodo; en posteriores, snapshot previo | se toma como base |
| Entradas | `entry` | suma (incluye recepción y recobro R) |
| Salidas | `exit` | resta (incluye consumos N y R) |
| Ajuste positivo | `adjustment_in` | suma |
| Ajuste negativo | `adjustment_out` | resta |
| Final | cálculo exacto | `inicial + entradas - salidas + ajuste positivo - ajuste negativo` |

Los importes son cantidades positivas a escala 3; la dirección procede del tipo.
`BigDecimal` calcula la fórmula y detecta desbordamientos, sin `float` ni
redondeos intermedios. Se preservan ambos acumulados de ajuste y se deriva su
neto. En consulta provisional se fija un `as_of` para esa evaluación; puede
variar en una consulta posterior.

### Periodo y tiempo efectivo

La relación explícita `inventory_movements.maintenance_period_id` es la fuente
principal de pertenencia. El cálculo valida que el Periodo pertenezca al Servicio
solicitado, que el saldo del movimiento pertenezca al mismo Servicio y que
`occurred_at` sea coherente con el rango inclusivo del Periodo. Una inconsistencia
causa rechazo visible; no se reasigna por inferencia de fecha. El instante
`as_of` excluye movimientos posteriores. `created_at` es auditoría de inserción y
nunca sustituye `occurred_at`. Los Periodos consecutivos son inclusivos por día
y el siguiente inicia el día posterior al anterior.

MV-063 confirma que `inventory_movements` tiene FK a saldo y Periodo, tipos
`initial`, `entry`, `exit`, `adjustment_in`, `adjustment_out`, cantidad y saldos
`DECIMAL(14,3) UNSIGNED`, `occurred_at`, actor y `created_at`; no tiene
`updated_at` y el modelo impide editar/eliminar. Sus índices incluyen
`(maintenance_period_id, occurred_at, id)` y
`(service_material_balance_id, occurred_at, id)`. `service_material_balances`
es único por Servicio/Material y guarda saldo actual. El modelo valida coherencia
Periodo/Servicio/saldo en aplicación; no equivale a FK compuesta física. Los
futuros escritores/cálculos deben revalidar estas relaciones y no presumir que
Eloquent protege escrituras SQL directas.

### Snapshot propuesto y materialización

Se recomienda un snapshot histórico canónico 1:1 con Periodo, consumible por el
Reporte futuro sin duplicar sus líneas. El diseño de tablas/campos está en
`docs/modelo-datos.md`: cabecera única por Periodo con
`materialized_at`/`materialized_by`; líneas únicas por snapshot/Material con FK,
snapshots de código, nombre, tipo N/R, unidad (nombre y símbolo), apertura,
entradas, salidas, ajustes positivo/negativo y cierre. Las FKs serían
restrictivas; cabecera y líneas serían inmutables tras insertarse. No se replica
Servicio, grupo, habilitación local ni reporte.

Periodo `open` sólo ofrece cálculo provisional de lectura, sin snapshot
persistido. El diseño propone crear el snapshot definitivo atómicamente con la
aprobación; cerrado no lo recalcula. `maintenance_periods` define estados `open`,
`submitted`, `changes_requested`, `approved` y `closed`, y marcas `submitted_at`,
`approved_at`, `closed_at`, pero el flujo implementado sólo permite que
`close()` marque `closed` desde `approved`: todavía no hay envío/aprobación de
Periodo. MV-074 integrará el snapshot a la transición aprobatoria, asegurará que
aprobado/cerrado tenga exactamente un snapshot y no reescribirá uno existente.

### MV-074 — implementación parcial y decisiones pendientes — 2026-12-21

Se implementaron las tablas y modelos canónicos del snapshot, la consulta
provisional para Periodo abierto y `MaintenancePeriodInventoryConsolidation`.
La materialización es transaccional, autorizada con los roles Administrador o
Jefe y el permiso existente `maintenance.period.manage`, sólo para Periodos
`approved`; las llamadas repetidas devuelven el corte existente. No se generan
movimientos ficticios ni se actualizan `service_material_balances`. La
continuidad se toma del snapshot anterior del mismo Servicio, no de su saldo
actual; se rechazan Periodos anteriores sin materializar, huecos periódicos,
movimientos fuera de fecha/Servicio y secuencias aritméticas inconsistentes.
`close()` no recalcula. Exige snapshot si hay movimientos asociados al Periodo
actual o si éste continúa un Periodo anterior ya materializado. Un movimiento
histórico de otro Periodo, sin una cadena de snapshots, no obliga por sí solo al
corte actual; así el cierre existente no se bloquea anticipadamente antes de
implementar la aprobación.

La materialización sólo se crea para Periodos aprobados (o se devuelve sin
recalcular si ya existe), rechaza Periodos cuyo inicio aún es futuro y valida
los movimientos contra el mismo instante que guarda como `materialized_at`.
Los movimientos fechados después de ese instante rechazan el corte. La
continuidad usa los movimientos del Periodo y el snapshot precedente del mismo
Servicio; no consulta, crea ni sincroniza `plant_materials` y no exige
habilitación local conforme a MV-072. La integración exacta pendiente
corresponde a la transacción futura que apruebe el Periodo: después de bloquear
Servicio y Periodo y validar autorización/estado,
invocar `MaintenancePeriodInventoryConsolidation::materialize()` antes de
confirmar la transición y el commit. No existe todavía esa operación de
aprobación; MV-074 no agrega una transición o interfaz para simularla.

El código confirma que el ciclo real de Periodos sólo implementa cierre desde
`approved`; no hay transición de envío/aprobación. Por tanto, la materialización
no se invoca automáticamente y la integración atómica con aprobación sigue
pendiente de MV-081/MV-082 o de la actividad que incorpore esa transición. No se
creó una pantalla o estado ficticio. No se implementó backfill automático: un
Periodo histórico cerrado sin snapshot requiere una decisión y operación
controlada explícita; no se reconstruye desde el saldo actual. `submitted` y
`changes_requested` no generan snapshots.

Los saldos inicial/final son `DECIMAL(14,3) UNSIGNED`; los flujos son
`DECIMAL(65,3) UNSIGNED`, validados con `BigDecimal`. SQLite acredita lógica y
esquema de prueba, no la semántica física de InnoDB/UNSIGNED ni concurrencia. La
validación MariaDB aislada y de locks queda pendiente si no se dispone del
socket autorizado. No se consultaron ni modificaron datos operativos.

## MV-075 — mínimos opcionales y advertencia visual — 2026-12-22

Responsable: usuario responsable del proyecto. Cada saldo Servicio/Material
puede tener `minimum_quantity` nullable `DECIMAL(14,3) UNSIGNED`; no configurarlo
significa no mostrar alerta de mínimo. La advertencia se activa estrictamente
cuando `quantity < minimum_quantity`; el saldo cero tiene señalización propia.
El mínimo es informativo: nunca rechaza entradas, salidas, recobros o ajustes, no
crea ni modifica movimientos y no forma parte de los snapshots inmutables MV-074.
La configuración reutiliza el Relation Manager existente de ajustes y las
autorizaciones actuales, sin permiso nuevo ni requisito de habilitación local
por Planta. Cambio de esquema: una migración aditiva nullable.

## MV-076 — consulta de existencias y movimientos por Servicio — 2026-12-22

Responsable: usuario responsable del proyecto. La consulta se incorpora al
detalle existente del Servicio con Relation Managers de sólo lectura. Las
existencias se leen de `service_material_balances`, incluyendo saldos cero y
materiales inactivos con histórico; los movimientos se leen por la relación del
Servicio y se ordenan por `occurred_at` e ID descendentes. Se reutilizan
`maintenance.inventory.view` y la Policy existente; no se agrega permiso,
escritura, migración ni materialización. Los cortes MV-074 permanecen separados
del saldo operativo actual.

## MV-080 — diseño de reporte único por Periodo — 2026-12-28

Referencia: solicitudes MV-080 y «Formalización de decisiones y cierre del diseño»
del responsable del proyecto, 2026-12-28. Alcance autorizado: diseño documental
aprobado; sin implementación. Se mantienen
las aclaraciones aprobadas de CIERRE-INVENTARIO-01: un reporte por Periodo,
selección editorial de cero a todos con orden, histórico íntegro, selección de
avances del corte exacto y todos los movimientos válidos en inventario.
Esta formalización sustituye las referencias anteriores que describían como
pendiente la aprobación de la frontera Periodo/Reporte, del estado único o de
la selección editorial. La regla de dominio `.ai/rules/kpgroup-domain.md` aún
contiene esa descripción histórica; no se modifica porque está fuera de los
cuatro archivos autorizados. Ante esa discrepancia rige esta decisión posterior
del responsable, sin interpretar que el diseño esté implementado.

Se aprueban como diseño una cabecera `maintenance_reports` 1:1 con Periodo y
listas JSON ordenadas de selecciones; Periodo conserva el estado único de
aprobación. La decisión reduce tablas y duplicación, pero traslada a aplicación la integridad
de referencias y concurrencia. El modelo, alternativas, límites temporales de
hallazgos, PDF privado y condición de no mezclar Servicios están en
[modelo de datos](modelo-datos.md#mv-080--reporte-único-por-periodo-diseño-aprobado-no-implementado).
El PDF aprobado debe conservarse como archivo oficial inmutable; sus referencias
vivas no garantizan reproducirlo. La arquitectura explica aprobación y manejo
del almacenamiento externo sin presumir atomicidad con SQL.

Un Periodo aprobado no vuelve a captura mediante el flujo ordinario; no se
implementarán reaperturas, versiones documentales ni modificaciones al PDF
aprobado. Las devoluciones anteriores a la aprobación usan el mismo Periodo.
La corrección de datos operativos conserva su trazabilidad y no presupone que
todos los registros sean editables. Para `none` se conservan Periodos y operación
sin exigir PDF o revisión editorial periódica; queda pendiente diseñar su cierre
operativo y snapshot sin omitir continuidad ni integridad.

Pendientes de decisión: formato y secuencia del folio P-04 y momento de asignación;
retención del PDF; instante temporal del reporte y
capturas tardías; tratamiento de hallazgos previos sin atención registrada;
P-02 de criticidad, P-03 de selección de fotos, P-05 de croquis y formato real
del reporte. No se inventan límites de fotos ni folio oficial; los detalles
técnicos del esquema y la plantilla siguen pendientes de implementación.

Dependencias del Gantt consultado (no se modifica): MV-081 envío y protección
del corte; MV-082 bandeja de revisión y preparación de la aprobación;
MV-083 selección ordenada de avances; MV-084 selección de hallazgos; MV-085
selección de evidencias privadas; MV-086 comentarios y solicitud de correcciones;
MV-087 reenvío y bitácora; MV-088 folio estable; MV-089 portada y croquis;
MV-090 actividades y fotografías. Según el Gantt, MV-091 aborda hallazgos,
MV-092 inventario, MV-093 aprobación y archivo inmutable y MV-094 descarga;
la integración aprobatoria con el snapshot debe concretarse al desarrollar ese
flujo, sin adelantarla aquí.
Los permisos `maintenance.report.*` ya figuran en el seeder: falta conectarlos
a Policies y confirmar la matriz del flujo, sin conceder permisos en este diseño.

## MV-081 — condiciones para enviar el Periodo — 2026-12-28

Referencia: ajustes posteriores a auditoría solicitados por el responsable del
proyecto. Los Servicios con frecuencia `none` no utilizan el envío editorial;
su cierre operativo sigue pendiente. Para las demás frecuencias, un Periodo
abierto puede enviarse desde su fecha final inclusive, según la zona horaria
configurada. No cambian la captura, el inventario ni las demás transiciones.

## MV-030 — apertura asistida de Periodos — 2026-12-29

Responsable funcional: responsable del proyecto; referencia: solicitud «Apertura
asistida de Periodos». Administrador y Jefe con `maintenance.period.manage`
confirman manualmente un solo Periodo. La propuesta es una lectura: semanal y
quincenal usan 7 y 15 días consecutivos; mensual conserva el aniversario original,
ajustado al último día disponible. Se respetan continuidad y último corte parcial
únicamente al terminar el Servicio. `none` conserva la captura manual de fechas y
sus validaciones anteriores. No se habilita edición de fechas ya creadas.

La confirmación revalida autorización, propuesta y vigencia bajo los bloqueos
existentes. Se sustituye la autorización anterior que permitía la apertura manual
a un Supervisor con permiso explícito; su captura ordinaria no cambia. No se crea
un Periodo al iniciar el Servicio ni al enviar otro. La apertura automática previa
de MV-030-A al capturar actividades continúa sin cambios; este ajuste no agrega
automatismos. MV-081 sigue pendiente de validación manual.

## Integridad cronológica de inventario — 2026-12-29

Decisión aprobada por el responsable del proyecto: para cada Servicio y material,
las entradas, salidas y ajustes deben tener una fecha efectiva igual o posterior
a la máxima ya registrada, incluidos los movimientos iniciales. Se permiten
varios movimientos de la misma fecha, en orden de registro. La fecha mínima se
comunica al rechazar; no se reconstruyen ni modifican movimientos anteriores.
La regularización retroactiva requiere una decisión y un proceso posteriores.

El levantamiento inicial debe tener fecha dentro del primer Periodo aplicable.
Una vez materializado, las operaciones posteriores válidas y los materiales
incorporados no invalidan su aplicación ni justifican duplicar movimientos
iniciales. Esta prevención protege la continuidad de cortes MV-074, pero no
repara inconsistencias históricas existentes ni implementa la aprobación de
Periodos; el envío a revisión MV-081 no se modifica.
