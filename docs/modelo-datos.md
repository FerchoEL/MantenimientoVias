# Modelo de datos — guía conceptual, verificar migraciones antes de generar

Referencias: [instrucciones](../AGENTS.md), [dominio](../.ai/rules/kpgroup-domain.md), [decisiones](decisiones-tecnicas.md), [plan operativo](../PLANS.md) y [estado](estado-proyecto.md).
Fuente: `fuentes/Documentacion_Proyecto_Mantenimiento_Vias_KPGroup_v1.1.pdf`, sección 7 (págs. 11–16) y 8 (pág. 18). Los tipos son **conceptuales**.

| Tabla | Atributos clave | Relaciones / restricciones |
|---|---|---|
| `clients` | id, name varchar(150), short_name varchar(80) nullable, active, timestamps | `hasMany(Plant)`; nombre corto opcional según aclaración aprobada posterior |
| `plants` | id, client_id, name varchar(150), short_name varchar(80) nullable, active, observations nullable | `belongsTo(Client)`; nombre único **dentro del cliente** según aclaración posterior |
| `tracks` | id, plant_id, name varchar(120), code varchar(50)?, sketch_disk varchar(40)?, sketch_path varchar(255)?, active, timestamps | `Plant hasMany Track`; `Track belongsTo Plant`; unique `(plant_id, name)` y `(plant_id, code)` (code nullable); `hasMany(TrackSection)` |
| `track_switches` | id, plant_id, code varchar(50), name varchar(120), description?, active, timestamps | `Plant hasMany TrackSwitch`; `TrackSwitch belongsTo Plant`; unique `(plant_id, code)`; no tiene hijos ni relación con Track |
| `track_sections` | id, track_id, name varchar(120), code varchar(50)?, active, timestamps | unique `(track_id, name)` y `(track_id, code)` (code nullable); solo `belongsTo(Track)`; nombre operativo manual |
| `maintenance_services` | id, plant_id, name, order_number?, start_date, end_date?, report_frequency, status, notes? | planta 1:N servicios |
| `maintenance_service_supervisors` | service_id, user_id, start_date, end_date?, active | asignaciones temporales N:M; no exclusividad |
| `maintenance_periods` | service_id, fechas, status, creador, envío, aprobación, cierre | servicio 1:N periodos |
| `maintenance_activity_categories/types` | categoría, concepto, subopción, unidad, location_type, inventory_behavior | conceptos jerarquizados |
| `maintenance_programs/items` | period_id, concepto, ubicación, fecha, asignado?, estado | programa por periodo |
| `maintenance_activities/photos` | period_id, concepto, ubicación, supervisor, fecha, estado, evidencia | fotos fuera de BD |
| `materials`, `plant_materials` | catálogo maestro global y habilitación por Planta | `materials.code` único; `plant_materials` tiene FKs restrictivas, `is_enabled` y único `(plant_id, material_id)`; no son saldos |
| MV-063/MV-064-C/MV-075: `service_material_balances`, `inventory_movements` | saldo materializado por Servicio/Material, con `minimum_quantity` opcional | FK nullable única desde movimiento inicial a línea aprobada; mínimo nullable `DECIMAL(14,3) UNSIGNED`, independiente por Servicio/Material; no duplicar Planta ni Servicio derivable del Periodo |
| MV-064-A: `inventory_liftings`, `inventory_lifting_lines`, `inventory_lifting_events` | captura inicial única por Servicio, revisión y evento de envío | encabezado único por Servicio; líneas únicas por levantamiento/revisión/material; eventos únicos por levantamiento/revisión/tipo; FKs restrictivas |
| MV-074: `maintenance_period_inventories` y `maintenance_period_inventory_lines` | snapshot canónico por Periodo y línea por Material con cantidades y atributos congelados | implementado en código y migraciones; cabecera única por Periodo, línea única por snapshot/Material; integración con aprobación pendiente |
| Diseño aprobado `maintenance_reports` (no implementado) | folio, selecciones JSON y artefacto documental único por Periodo | FK única al Periodo; aprobación en el estado del Periodo |
| Alternativa histórica `maintenance_report_activity_progresses`, `maintenance_report_findings` | selección editorial exacta y ordenada | pivotes descartados para el MVP a favor de listas JSON en cabecera |
| `maintenance_findings` | servicio, periodo, fecha de detección, descripción, capturista, ubicación opcional y atención opcional | Periodo y detección originales conservados; `resolved_at` y `resolved_by` registran la atención desde MV-079 |

## MV-059 / MV-060 — catálogo global de materiales

El diseño aprobado separa `materials` como maestro global y `plant_materials`
como habilitación local sin copia de atributos. Cada código KP identifica un
material independiente, incluido Nuevo/Recobro; `N` y `R` no son conversiones de
saldo. Desde MV-060, `material_groups` es el catálogo global administrable con
`id`, `name` único, `is_active` y timestamps. `materials` tiene PK técnica,
`code` único global (máximo 30, normalizado en mayúsculas y sin espacios
externos), `name` no único (máximo 160), `material_group_id` obligatorio con FK
restrictiva a `material_groups`, `type` `N/R`, `unit_id` obligatorio con FK
restrictiva a `maintenance_units`, `is_active` y timestamps. La unidad y el
grupo sólo pueden asignarse si están activos; el formulario propone `Pieza (pza)`
activa por su nombre y símbolo, no por un ID supuesto. No hay conversiones ni
cantidades.

Desde MV-061, la relación local `plant_materials` tiene PK técnica, FKs
restrictivas a Planta y Material, `is_enabled` y unique `(plant_id, material_id)`;
se reactiva la misma fila, no se duplica ni borra histórico. Sus relaciones
Eloquent son `Plant::plantMaterials()` y `Material::plantMaterials()`; la
asociación permanece disponible para administración y restricciones futuras.
En la fase operativa MV-072, los movimientos consultan el catálogo global activo
y no requieren habilitación local.

No se almacenan existencias ni movimientos en estas dos entidades. La baja local
no afecta otras Plantas, existencias ni relaciones históricas. Una baja global
conserva relaciones y bloquea operaciones ordinarias futuras sin modificar las
relaciones locales. La confirmación operativa de `Pieza` para todos los materiales,
la auditoría por usuario, la condición adicional de saldo y la validación del
archivo oficial se documentan en `diseno-catalogo-materiales-mv059.md`.

## AUD-INVENTARIO-01 — inventario por Servicio (diseño, sin esquema)

La decisión funcional del 2026-12-09 sustituye la propuesta previa de saldo único
por Planta para este flujo: cada Servicio tendrá su inventario inicial, saldo
operativo y movimientos independientes. La Planta se deriva desde el Servicio y
`plant_materials` continúa siendo sólo habilitación local. La continuidad aprobada
es `final del Periodo N → inicial del Periodo N+1` entre Periodos consecutivos
del mismo Servicio; la propuesta FIX-AUD-INVENTARIO-01 conserva un único snapshot
por Periodo que consume el Reporte. No hay transferencia entre contratos o Plantas.
La especificación, diccionario, índices y decisiones pendientes están en
[auditoria-modelo-inventarios-por-servicio.md](auditoria-modelo-inventarios-por-servicio.md).

## MV-063 — estructura base de movimientos auditables

MV-063 implementa únicamente persistencia base; no agrega captura, aprobación,
saldo automático, inventarios por Planta ni movimientos operativos.

| Tabla/campo | Procedencia y propósito | Derivable / controles |
|---|---|---|
| `service_material_balances.id` | Identidad técnica del saldo | No contiene información de negocio |
| `maintenance_service_id` | Servicio dueño del saldo | FK restrictiva; Planta se deriva del Servicio |
| `material_id` | Material global del saldo | FK restrictiva; grupo, tipo N/R y unidad se derivan de `materials` |
| `quantity` | Saldo materializado, `DECIMAL(14,3)`, no negativo, default `0.000` | Único por `(maintenance_service_id, material_id)`; no es una captura ni una conversión N/R |
| `created_at`, `updated_at` | Ciclo de vida de la fila de saldo | Se actualizan junto con la entidad balance |
| `inventory_movements.id` | Identidad técnica del evento | Histórico inmutable mediante el modelo |
| `service_material_balance_id` | Saldo Servicio/Material afectado | FK restrictiva; identifica Servicio y Material indirectamente |
| `maintenance_period_id` | Periodo al que pertenece el evento | FK restrictiva; el modelo exige que Periodo y saldo sean del mismo Servicio |
| `maintenance_activity_id` | Actividad relacionada, nullable | FK restrictiva cuando existe; el modelo exige el mismo Servicio del Periodo |
| `inventory_lifting_line_id` | Línea origen de un movimiento inicial, nullable | FK restrictiva y unique; un movimiento inicial por línea aprobada; los demás tipos no informan este campo |
| `type` | `initial`, `entry`, `exit`, `adjustment_in`, `adjustment_out` | Enum PHP y validación del modelo; no hay catálogo/tabla adicional |
| `quantity` | Magnitud positiva del movimiento, `DECIMAL(14,3)` | Sin signo embebido; el tipo define sumar o restar |
| `balance_before`, `balance_after` | Saldos exactos antes/después, `DECIMAL(14,3)` | El modelo valida el efecto aritmético según tipo; no se usan floats |
| `occurred_at` | Fecha/hora efectiva del evento | Se conserva separada del registro técnico |
| `performed_by` | Usuario actor del evento | FK restrictiva |
| `reason` | Motivo opcional para tipos ordinarios; requerido para ajustes | No se infiere ni se reemplaza por otro dato |
| `created_at` | Fecha/hora de registro | Generada al insertar; no existe `updated_at` |

Índices: saldo único por Servicio/Material; movimientos por saldo/fecha/id,
Periodo/fecha/id y actividad. Todas las FKs restringen borrado y actualización.
La BD usa columnas DECIMAL unsigned para cantidades/saldos no negativos; la
prueba SQLite verifica estructura y reglas del modelo, mientras la comprobación
MariaDB dedicada está condicionada a una instancia aislada. SQLite no representa
por sí sola la garantía unsigned de MariaDB.

La correspondencia entre Servicio del saldo, Servicio del Periodo, Servicio de
la actividad y Servicio/revisión/material de la línea origen es validación de
aplicación, no una FK compuesta; escrituras SQL directas o Query Builder pueden
eludirla. La FK de origen y su índice único son físicos. Las operaciones futuras
deben además validar estado del Periodo, fechas, autorización, concurrencia y
vigencia de catálogo. No se alteran `plant_materials` ni sus habilitaciones.

### MV-065 — entradas de inventario — 2026-12-14

No requiere cambios de esquema. Cada entrada crea un `inventory_movements` de
tipo `entry`, con `inventory_lifting_line_id = NULL`, Periodo existente, actor,
fecha efectiva, cantidad positiva y snapshots exactos `balance_before` / `balance_after`.
Actualiza la fila existente de `service_material_balances` identificada por
Servicio/Material dentro de la misma transacción; no crea saldos para materiales
fuera del inventario inicial aprobado y materializado. La cantidad y el saldo
usan `BigDecimal` a escala 3 y respetan `DECIMAL(14,3)`.

La vista de Servicio presenta únicamente entradas en su historial, derivando
Material y Servicio mediante saldo, y mostrando Periodo, fecha y responsable.
Los movimientos permanecen inmutables. Las validaciones de pertenencia entre
Servicio, Periodo, saldo y origen inicial son de aplicación además de las FKs;
no equivalen a restricciones compuestas de MariaDB.

### MV-066 — salidas de inventario ligadas a actividad

No requiere cambios de esquema. Cada salida crea un movimiento `exit` con
`maintenance_activity_id` obligatorio, `inventory_lifting_line_id = NULL`, el
Periodo abierto resuelto desde la fecha efectiva, actor, observaciones y saldos
anterior/posterior. `quantity` es positiva; el tipo determina la resta. El saldo
se actualiza en la misma transacción y se bloquea por Servicio/Material. Sólo
se aceptan actividades del mismo Servicio en estado `pending` o `in_progress`,
sin marca de cancelación; la salida no modifica la actividad, avances ni Programa.

La salida requiere el inventario inicial aprobado y completamente materializado,
Material global activo y saldo suficiente; no requiere una asociación habilitada
en `plant_materials`. El
historial del Relation Manager es de sólo lectura. La coherencia entre actividad,
saldo y Periodo continúa siendo una validación de aplicación además de las FKs;
las operaciones futuras deben invocar la frontera transaccional y no asumir que
Eloquent equivale a restricciones físicas compuestas de MariaDB.

### MV-075 — mínimos opcionales de inventario — 2026-12-22

`service_material_balances.minimum_quantity` es nullable `DECIMAL(14,3) UNSIGNED`.
Un valor nulo desactiva la alerta; sólo existe advertencia cuando el saldo exacto
es menor al mínimo. El saldo cero se identifica visualmente aunque no se haya
configurado mínimo. El mínimo no interviene en entradas, salidas, recobros,
ajustes ni en la consolidación inmutable de MV-074; no se agrega habilitación por
Planta ni se modifica el historial de movimientos.

### MV-076 — consulta operativa por Servicio — 2026-12-22

La interfaz usa las relaciones existentes `MaintenanceService::serviceMaterialBalances()`
y `MaintenanceService::inventoryMovements()`. Para mostrar código, material,
tipo, unidad, Periodo y responsable, las tablas cargan sus relaciones; no se
crean tablas ni se alteran saldos, movimientos o snapshots.

### MV-076 — consulta operativa por Servicio — 2026-12-22

La interfaz usa las relaciones existentes `MaintenanceService::serviceMaterialBalances()`
y `MaintenanceService::inventoryMovements()`. Para mostrar código, material,
tipo, unidad, Periodo y responsable, las tablas cargan sus relaciones; no se
crean tablas ni se alteran saldos, movimientos o snapshots.

### CIERRE-INVENTARIO-01 — selección editorial y alcance exacto del Reporte

`MaintenanceActivity` representa la identidad lógica por Servicio y no tiene
`maintenance_period_id`; `MaintenanceActivityProgress` sí referencia el Periodo.
Una actividad puede acumular avances en distintos Periodos. Por ello, como
propuesta mínima, la selección editorial del Reporte debe persistir renglones de
avance explícitos del Periodo del Reporte (con orden y snapshots suficientes para
reproducir el documento aprobado), agrupables por actividad al presentar. No se
debe seleccionar la actividad y expandir automáticamente todo su historial.
La propuesta histórica de tablas y campos no está implementada y fue sustituida
por la selección JSON aprobada en MV-080. Como nombres conceptuales se sugirieron `maintenance_report_activity_progresses`
(reporte, avance del periodo, orden, `selected_by`, `selected_at` y snapshots
reproducibles) y `maintenance_report_findings` (reporte, hallazgo, orden y
actor/fecha de selección). Eran opciones de diseño, no tablas implementadas;
la futura trazabilidad de transiciones de Periodo no sustituye la selección.

La selección de actividades/hallazgos puede ser de cero a todos y permite orden
editorial. Excluir o deseleccionar conserva el histórico operativo y no cambia
actividades, avances, estados, evidencias, cantidades ni inventario. El resumen
de inventario se forma con todos los movimientos válidos del Periodo, incluidos
los ligados a actividades omitidas del PDF. El vínculo uno-a-uno Reporte–Periodo
proviene de RC-022; MV-080 aprobó utilizar el estado del Periodo como única
aprobación del Reporte, todavía sin implementar.

## MV-006 → MV-008: acuerdos posteriores confirmados
1. `clients.short_name` y `plants.short_name` son opcionales (nullable), confirmados por el responsable el 2026-10-26; ver [decisiones técnicas](decisiones-tecnicas.md).
2. Los nombres de planta son únicos dentro de un mismo cliente; distintas empresas pueden tener plantas con el mismo nombre. Definir explícitamente si comparación ignora mayúsculas/espacios de acuerdo con collation MariaDB real y documentar la decisión.
3. Desactivar un cliente conserva plantas y todos los registros históricos; bloquear nuevas operaciones bajo cliente inactivo sin desactivar plantas en cascada.
4. Mantener desactivación lógica (`active`) y relaciones históricas; no `ON DELETE CASCADE` para borrar histórico.
5. La lectura histórica autorizada se conserva. La creación de nuevas plantas para clientes inactivos queda bloqueada en esta fase por decisión expresa. Clasificar las demás operaciones por módulo y resolver correcciones, cambios de cliente, reactivaciones y cierres en [decisiones técnicas](decisiones-tecnicas.md) antes de implementar la acción afectada.

## Pruebas del bloque
- Cliente y planta con short_name nulo; planta vinculada a cliente.
- Unicidad planta dentro de cliente y duplicidad entre clientes permitida.
- Cliente inactivo no elimina ni desactiva plantas; impedir nuevas operaciones conforme regla aprobada.
- Integridad de foreign keys, manejo de cambios de cliente y autorización de recursos.

## MV-006 — correspondencia del diseño implementado

Fuente original contrastada: documentación v1.1, sección 7 (clientes/plantas,
página 11); secciones 3 y 18 para nombres neutrales, 6 para RF-001/RF-002,
8 para Client hasMany Plant / Plant belongsTo Client, 16 para AC-12 y 17 para
integridad referencial. La sección 9 define autorización para los módulos futuros;
no se implementan permisos ni interfaces en este bloque.

El original describe tipos conceptuales y no explicita nullable en ambos nombres
cortos ni unicidad de planta por cliente; esas decisiones proceden de las
aclaraciones posteriores y de la solicitud de implementación, no del PDF.

- clients: id BIGINT UNSIGNED PK; name VARCHAR(150) NOT NULL;
  short_name VARCHAR(80) NULL; active BOOLEAN NOT NULL DEFAULT true; timestamps.
- plants: id BIGINT UNSIGNED PK; client_id BIGINT UNSIGNED NOT NULL;
  name VARCHAR(150) NOT NULL; short_name VARCHAR(80) NULL;
  active BOOLEAN NOT NULL DEFAULT true; observations TEXT NULL; timestamps.
- FK plants.client_id → clients.id con ON DELETE RESTRICT;
  índice único plants(client_id, name). Sin índices redundantes ni columnas extra.
- Modelos App\Models\Client y App\Models\Plant: Fillable explícito siguiendo User,
  casts() boolean para active, HasFactory, HasMany/BelongsTo tipados.
- Defaults aplicados por la BD; recargar un modelo recién creado si se necesita
  observar un valor omitido que procede del default de la tabla.
- Validación de cliente inactivo centralizada en creating de Plant; justificación
  y límites documentados en decisiones-tecnicas.md. No se filtra globalmente el
  histórico ni se alteran plantas cuando cambia Client.active.

La estructura generada no acredita ejecución en MariaDB: ver el estado MV-007
parcial y las validaciones SQLite/MariaDB en [estado](estado-proyecto.md).

## MV-011/MV-012 — vías y cambios (29-10-2026)

Fuente contrastada: documentación funcional v1.1, secciones 3 (jerarquía), 4
(RN-005 y RN-026), 6 (RF-003 a RF-005), 7 (atributos), 8 (relaciones) y 9
(matriz de autorizaciones). Alcance implementado solo para Track y TrackSwitch;
TrackSection, interfaces y permisos específicos quedan fuera de este bloque.

- `tracks`: `id` BIGINT UNSIGNED PK; `plant_id` BIGINT UNSIGNED NOT NULL con FK
  a `plants.id` y `ON DELETE RESTRICT`; `name` VARCHAR(120) NOT NULL; `code`
  VARCHAR(50) NULL; `sketch_disk` VARCHAR(40) NULL; `sketch_path` VARCHAR(255)
  NULL; `active` BOOLEAN NOT NULL DEFAULT true; timestamps.
- `track_switches`: `id` BIGINT UNSIGNED PK; `plant_id` BIGINT UNSIGNED NOT NULL
  con FK a `plants.id` y `ON DELETE RESTRICT`; `code` VARCHAR(50) NOT NULL;
  `name` VARCHAR(120) NOT NULL; `description` TEXT NULL; `active` BOOLEAN NOT
  NULL DEFAULT true; timestamps.
- Las FKs a `plants.id` proporcionan sus índices; además, `tracks` tiene unique
  `(plant_id, name)` y `track_switches` unique `(plant_id, code)`, conforme a la
  aprobación funcional del 2026-10-29. No se modifica automáticamente ningún
  código. No existe `track_id` en `track_switches`.
- Modelos tipados `Track::plant()`, `TrackSwitch::plant()`, `Plant::tracks()` y
  `Plant::trackSwitches()`; factories asignan una planta por defecto. `active`
  se castea a boolean. No hay SoftDeletes. Desde MV-018, `sketch_disk` y
  `sketch_path` identifican un único croquis privado fuera de la base de datos;
  al reemplazarlo, la referencia cambia y el objeto anterior se conserva hasta
  que se apruebe su retención.
- Ajuste aprobado el 2026-11-03: el código opcional de Track también es único
  por Planta cuando no es `NULL`, mediante una migración incremental que conserva
  el índice `(plant_id, name)`. Se permiten varios códigos `NULL` por Planta y
  códigos iguales en Plantas distintas; la validación de edición ignora la vía
  actual.

## MV-013/MV-014 — tramos (diseño inicial sustituido el 02-11-2026)

Fuente contrastada: documentación funcional v1.1, secciones 3, 4 (RN-005/RN-026),
6 (RF-003 a RF-005), 7 y 8; aclaraciones funcionales aprobadas en la solicitud
Semana 02.

- Diseño inicial del 29-10-2026: el esquema incluía referencias opcionales a
  cambios de vía. La aclaración funcional del responsable del 02-11-2026 sustituye
  esa parte: el tramo pertenece solo a Track; el nombre es un identificador manual
  que puede ser, por ejemplo, `C1-C2`, `C1-V2` o `C4-Patio`. No se interpreta ni
  genera relaciones con cambios, vías nombradas o lugares en sus extremos.
- Esquema vigente: `id` BIGINT UNSIGNED PK; `track_id` BIGINT UNSIGNED NOT NULL;
  `name` VARCHAR(120) NOT NULL; `code` VARCHAR(50) NULL; `active` BOOLEAN NOT NULL
  DEFAULT true; timestamps. Unique `(track_id, name)` y, mediante migración
  incremental, `(track_id, code)`; FK `track_id → tracks.id` con
  `ON DELETE RESTRICT`. Código opcional, único dentro de la Vía cuando se
  proporciona; se permiten múltiples NULL y reutilización en otras Vías.
- `Track::sections()` y `TrackSection::track()` son las relaciones Eloquent.
  `start_switch_id` y `end_switch_id` fueron retirados por una migración correctiva;
  no forman parte del esquema vigente.
- En creación se exige cliente, planta y vía activos. La baja de esos catálogos no
  desactiva ni elimina tramos ni bloquea sus ediciones generales.
- Administración disponible por dos interfaces con el mismo modelo y Policy:
  `SectionsRelationManager` dentro de Editar Vía y el catálogo independiente
  Tramos, donde se elige la Vía; en edición la propietaria permanece fija.
- La inactividad bloquea altas nuevas, pero no desactiva registros relacionados;
  las ediciones no reciben un bloqueo general. Sin SoftDeletes ni campos de
  kilometraje, longitud física, numeración o coordenadas.

## MV-021 — diseño de MaintenanceService — 2026-11-04

Diseño documental para revisión; no implementa tabla, modelo ni interfaces.
Fuente contrastada: documentación v1.1, sección 7, página impresa 12 (atributos),
secciones 8–9 (relaciones/acceso) y 13 (estados); reglas originales RN-001…003,
RN-026, RC-002/003/029/032…035. La solicitud «Semana 03 — MV-021» confirma el
alcance. Las propuestas pendientes se identifican en
[decisiones técnicas](decisiones-tecnicas.md#mv-021--acuerdos-y-propuestas-del-modelo--2026-11-04).

### Entidad y atributos

`MaintenanceService` representa un servicio de mantenimiento de una sola Planta,
con identidad propia, fechas, pedido/contrato opcional y periodicidad de reporte.
El Cliente se obtiene mediante Plant; no se duplica `client_id` ni se almacena un
supervisor único en el servicio. La frecuencia no representa su duración total.

| Atributo | Tipo físico propuesto | ¿NULL? | Significado / origen |
|---|---|---|---|
| `id` | BIGINT UNSIGNED, PK, autoincremental | No | Identidad; unsigned/autoincrement derivados de las convenciones existentes |
| `plant_id` | BIGINT UNSIGNED, FK a `plants.id` | No | Planta propietaria; tipo compatible con el esquema MariaDB inspeccionado |
| `name` | VARCHAR(150) | No | Nombre del servicio, fuente v1.1 |
| `order_number` | VARCHAR(80) | Sí | Referencia textual de pedido/contrato, no importe ni folio de reporte |
| `start_date` | DATE | No | Inicio del servicio |
| `end_date` | DATE | Sí | Fin; NULL significa sin fecha final definida |
| `report_frequency` | VARCHAR(20) | No | `weekly`, `biweekly`, `monthly`, `none`; fuente admite enum/string, longitud técnica propuesta |
| `status` | VARCHAR(20) | No | `planned`, `active`, `completed`, `cancelled`; fuente admite enum/string, longitud técnica propuesta |
| `notes` | TEXT | Sí | Notas opcionales |

No se establece default funcional: se propone `planned` para aprobación; la
frecuencia deberá seleccionarse expresamente. No se añaden `active`, `deleted_at`,
importes, adjuntos ni campos de auditoría. La tabla de la fuente no enumera
`created_at`/`updated_at`; aunque los modelos existentes los usan, su incorporación
queda pendiente. Si se aprueban, serían TIMESTAMP nullable según `timestamps()`;
si se mantiene exactamente esta tabla, el futuro modelo deberá deshabilitar los
timestamps automáticos. No confundir estos timestamps con auditoría de actores.

Propuesta técnica: enums PHP respaldados por string `ReportFrequency`
(`Weekly`, `Biweekly`, `Monthly`, `None`) y `MaintenanceServiceStatus`
(`Planned`, `Active`, `Completed`, `Cancelled`), con los valores persistidos de la
tabla y etiquetas españolas en la futura UI. Usar `casts()` para ambos enums y
`date` para las dos fechas; `Rule::enum` para validar entradas. Mantener relaciones
tipadas y asignación explícita siguiendo los modelos existentes. No crear archivos
ni nuevas carpetas en esta fase. VARCHAR evita acoplar la ampliación del catálogo
a un ENUM SQL, pero el cast no impide SQL inválido: un CHECK de pertenencia es una
opción técnica a decidir y probar en MariaDB durante MV-022.

### Relaciones lógicas y dependencias

```mermaid
erDiagram
    Client ||--o{ Plant : contiene
    Plant ||--o{ MaintenanceService : tiene
    MaintenanceService ||--o{ MaintenanceServiceSupervisor : asignaciones_futuras
    User ||--o{ MaintenanceServiceSupervisor : supervisor
    MaintenanceService ||--o{ MaintenancePeriod : periodos_futuros
```

- Propuestas para MV-022: `Plant::maintenanceServices(): HasMany` y
  `MaintenanceService::plant(): BelongsTo`. No se modifican ahora los modelos.
- Futuras: `MaintenanceService::supervisorAssignments(): HasMany` y
  `MaintenanceService::periods(): HasMany`; cada asignación pertenece al servicio
  y a User; cada periodo pertenece al servicio. Los nombres de clase/método son
  propuestas, no código existente. Asignaciones: MV-025/026; autorización: MV-027;
  simultaneidad: MV-028; periodos: MV-029/030.
- Precisión respecto al resumen conceptual anterior: la sección 7 de v1.1 llama
  a ambas FKs futuras **`maintenance_service_id`**, no `service_id`. Este último
  era abreviatura del resumen, no un nombre aprobado de columna. Se conserva el
  resumen histórico y se explicita aquí la correspondencia para MV-021.
- RN-001 permite varios supervisores por servicio y varias asignaciones de un
  supervisor entre servicios/plantas, con fechas superpuestas. No habrá unicidad
  de `plant_id`, supervisor o intervalos que imponga exclusividad. Las reglas de
  repetición de una asignación al mismo servicio se resolverán en MV-025.

### Integridad, validación e índices propuestos

- PK `id`; FK obligatoria `plant_id → plants.id`, con `ON DELETE RESTRICT` y sin
  cascadas de actualización. El índice de soporte de la FK basta inicialmente;
  no duplicarlo. La FK impide borrar una Planta referenciada, **no** borrar el
  Servicio: proponer denegación de eliminación en aplicación y FKs restrictivas
  desde asignaciones/periodos cuando existan. Conservar el histórico es regla
  aprobada; impedir también borrar servicios sin dependencias es propuesta.
- Validar nombre requerido y máximo 150; pedido nullable/string/máximo 80; notas
  nullable/string; planta existente; fecha inicial válida; fecha final nullable
  y, como propuesta a aprobar, `after_or_equal:start_date`. Permitir fechas iguales
  admitiría servicio de un día. No exigir inicio futuro ni fin por estado sin decisión.
- No proponer UNIQUE sobre `plant_id`, nombre, pedido o fechas mientras no exista
  regla aprobada. Servicios simultáneos no equivalen a duplicados accidentales.
  Un índice no único `(plant_id, status)` solo se justificaría con consultas reales
  del futuro listado; no añadir índices aislados de baja selectividad ni un índice
  para pedido sin evidencia de uso. No se decide normalización/collation implícita.
- El bloqueo general de nuevas operaciones bajo Cliente inactivo está aprobado.
  Su clasificación concreta para alta de servicios y el tratamiento de Planta
  inactiva deben confirmarse: se propone exigir ambos activos al crear, sin
  modificar servicios existentes al desactivar. Una FK no valida estados activos.
- Lectura histórica autorizada debe conservarse. No se infieren prohibiciones de
  corrección, reasignación de Planta, reapertura o cierre por inactividad. Definir
  estas operaciones antes de implementarlas; no trasladar automáticamente reglas
  específicas de Vías/Tramos al Servicio.
- RC-029 y v1.1 §13 describen `planned → active → completed / cancelled`.
  No se deducen automatismos por fecha, cancelación directa desde planned,
  reaperturas ni efectos en periodos/asignaciones. La matriz detallada se valida
  en MV-024. Finalizar o cancelar conserva relaciones e histórico.
- `none` significa sin reporte, no sin operación ni sin Periodos: RN-003 sigue
  exigiendo un periodo vigente para actividades, hallazgos y movimientos. Quedan
  pendientes su delimitación/apertura/cierre y la interacción con reportes; no
  crear un periodo ilimitado ni cortes automáticos por inferencia.
- La relación entre vigencia del Servicio y asignaciones requiere decidir límites
  inclusivos, asignación sin fin en servicio con fin, fechas fuera del servicio y
  cambios retroactivos. Se propone contener asignaciones dentro de la vigencia,
  preservando siempre la superposición entre servicios; pendiente para MV-025.
- RC-003/035 exige alcance por asignación vigente también en acceso por ID; esta
  dependencia no autoriza modificar permisos, roles ni Policies en MV-021.

### Casos revisados (evaluación de diseño, no pruebas ejecutadas)

| Caso | Evaluación y límites |
|---|---|
| A — semanal | `weekly` representa la frecuencia; el servicio puede durar múltiples semanas. Día de corte y primer/último periodo parcial pendientes de MV-029. |
| B — quincenal | `biweekly` válido; falta decidir quincenas de calendario frente a intervalos de 14/15 días. No codificar una interpretación todavía. |
| C — simultáneos | Dos servicios activos de la misma Planta con fechas superpuestas son representables; no hay UNIQUE de Planta ni restricción de solapamiento. Duplicidad de nombre/pedido pendiente. |
| D — supervisor compartido | Asignaciones independientes permiten servicios de distintas Plantas en fechas superpuestas; sin FK directa del Servicio a un supervisor único. |
| E — sin terminación | `end_date = NULL` conserva inicio obligatorio; no implica estado eterno ni genera cierre automático. |
| F — finalización/cancelación | Cambio de estado conserva identificadores, asignaciones y periodos históricos. Efectos operativos sobre registros abiertos y correcciones pendientes de definición. |

El modelo representa A–F sin exclusividad; no acredita su implementación.
MV-018 permanece pendiente de autorización corporativa de Google Cloud Storage
y no bloquea este análisis. Próxima actividad del Gantt: MV-022, únicamente tras
revisión/aprobación del modelo y de las decisiones que afecten su implementación.


## MV-021 / MV-029 / MV-030 — periodicidad quincenal aprobada — 2026-11-04

Aclaración posterior aprobada por el usuario responsable del proyecto el
4 de noviembre de 2026. Sustituye exclusivamente la incertidumbre del caso B
anterior sobre quincenas de calendario o intervalos de 14/15 días; el análisis
original se conserva como historial. Referencia: solicitud «Actualización de
decisión funcional MV-021 / MV-029 / MV-030» y registro en
[decisiones técnicas](decisiones-tecnicas.md).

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

Esta actualización solo define el criterio funcional; no cambia atributos ni
implementa generación de periodos, migraciones, modelos, formularios o
notificaciones. Los demás pendientes del diseño permanecen abiertos.

## MV-024 — transiciones de estado de MaintenanceService — 2026-11-06

La transición administrativa se centraliza en `MaintenanceService::transitionTo()`;
`canTransitionTo()` contiene la única matriz de dominio. La operación vuelve a
leer la fila con `lockForUpdate()` dentro de una transacción antes de decidir y
guardar, por lo que no depende del estado que pudiera tener una instancia o botón
renderizado previamente. El mismo estado devuelve `false`, no guarda y no genera
una actualización de timestamps.

| Estado actual | Destinos permitidos | Destinos rechazados |
|---|---|---|
| `planned` | `active` | `planned`, `completed`, `cancelled` |
| `active` | `completed`, `cancelled` | `planned`, `active` |
| `completed` | ninguno | `planned`, `active`, `completed`, `cancelled` |
| `cancelled` | ninguno | `planned`, `active`, `completed`, `cancelled` |

Las acciones Filament `Iniciar Servicio`, `Finalizar Servicio` y `Cancelar Servicio`
reutilizan esa operación. Solo aparecen para los estados aplicables, exigen
confirmación, comprueban `update` en servidor y notifican en español. No hay
selector libre de estado, cancelación desde `planned`, reapertura, automatismo por
fechas ni generación de Periodos. La finalización no completa `end_date` cuando es
NULL y no altera Planta, pedido, periodicidad, fechas, relaciones ni histórico.

El rechazo de una transición lanza `ValidationException`; la acción lo convierte
en notificación de error sin persistir cambios parciales. La fila bloqueada hace
que solicitudes repetidas u obsoletas se evalúen contra el estado persistido.
Operaciones SQL directas, actualizaciones masivas o escrituras sin eventos pueden
eludir esta lógica de Eloquent y no tienen protección universal física.

La cancelación `planned → cancelled`, las reaperturas y cualquier efecto sobre
asignaciones, Periodos, captura, reportes o aprobaciones siguen pendientes. La
coordinación futura corresponde a MV-025/026, MV-027/028, MV-029/030 y módulos
posteriores; Servicio Finalizado no equivale a Reporte Aprobado.


## MV-022 — Servicio implementado — 2026-11-04

La solicitud «Semana 03 — MV-022» aprueba MV-021 con estado inicial `planned`,
altas solo bajo Cliente y Planta activos, nombres y pedidos repetibles,
conservación sin eliminación física, fin opcional no anterior al inicio y
timestamps Laravel. Esta sección actualiza los pendientes históricos correspondientes.

Esquema implementado en la migración
`2026_11_04_201927_create_maintenance_services_table.php`: id BIGINT UNSIGNED PK
autoincremental; plant_id BIGINT UNSIGNED NOT NULL, FK a plants.id con DELETE
RESTRICT; name VARCHAR(150) NOT NULL; order_number VARCHAR(80) NULL; start_date
DATE NOT NULL; end_date DATE NULL; report_frequency VARCHAR(20) NOT NULL sin
default; status VARCHAR(20) NOT NULL DEFAULT planned; notes TEXT NULL;
created_at/updated_at TIMESTAMP NULL. Sin UNIQUE salvo PK, sin columnas adicionales.

`MaintenanceService::plant()` y `Plant::maintenanceServices()` son relaciones
tipadas. Modelo con HasFactory, Fillable explícito, casts date y enums string
`App\ReportFrequency` / `App\MaintenanceServiceStatus`. Se conservó el destino
predeterminado de `make:enum`, sin crear una carpeta base nueva. Factory con Planta
válida, inicio fijo reproducible, fin/pedido/notas nulos y frecuencia semanal;
acepta overrides mediante state/create para fechas, frecuencia, estado y duplicados.
El default planned existe en BD y modelo para observarlo antes de guardar.

Validaciones de modelo en saving: nombre requerido/máximo 150, pedido opcional/
máximo 80, inicio requerido/date, fin nullable/date/after_or_equal:start_date,
frecuencia y estado requeridos y validados contra enums, notas opcionales string.
En creating se consulta infraestructura activa sin confiar en relaciones cargadas.
En deleting se rechaza la eliminación mediante ValidationException.
La FK garantiza existencia de Planta; no comprueba estados activos.

No hay CHECK: coherencia de fechas y dominios se validan en Laravel. SQLite no
impone longitudes VARCHAR ni unsigned como MariaDB. La FK, nulabilidad y default
se probaron en SQLite; la migración no se ejecutó en MariaDB. Eventos se omiten
con operaciones masivas, SQL directo y escrituras silenciosas: no son una barrera
física universal de validación o borrado. Ningún flujo implementado debe usarlas
para eludir estas reglas. La comprobación de activos no es atómica ante una
desactivación concurrente; resolver coordinación en futuros escritores.

`planned` significa registrado y pendiente de inicio operativo, independiente del
Programa de trabajo. Etiquetas futuras: planned «Planeado», active «En ejecución»,
completed «Finalizado», cancelled «Cancelado»; frecuencias «Semanal», «Quincenal»,
«Mensual», «Sin reporte». No se implementan UI ni transiciones.
La periodicidad la configura el responsable autorizado por Servicio al crearlo;
no la elige el Supervisor durante captura. `order_number` no determina acceso.

Para MV-025…028: asignaciones temporales N:M, simultáneas y superpuestas entre
Plantas; un Servicio vigente podrá abrirse directamente, varios requerirán elegir
entre asignados; impedir acceso ajeno por ID/peticiones. No hay aún relaciones de
asignaciones ni Policies operativas. MV-029/MV-030 implementará quincenas de 15 días
naturales desde start_date, extremos incluidos, conforme al ejemplo ya registrado;
no quincenas calendario. `none` no elimina la obligación futura de Periodo vigente.
Último periodo parcial, cortes semanales/mensuales y cambios de frecuencia siguen
pendientes. Recordatorios por correo: requisito futuro dependiente de Periodos y
Programa de trabajo, sin diseño ni implementación aquí.


## MV-023 — administración Filament de Servicios — 2026-11-04

Se implementa `MaintenanceServiceResource` en Servicios → Servicios de
mantenimiento, con listado, creación y edición, reutilizando el modelo MV-022.
No se altera el esquema ni la migración. Los enums incorporan HasLabel con las
etiquetas españolas aprobadas; sus valores persistidos permanecen iguales.

Alta: Cliente activo requerido como dato auxiliar no persistido; su cambio limpia
Planta. Planta requerida, activa y perteneciente al Cliente seleccionado, validada
en servidor mediante reglas exists y opciones de relación filtradas. Se conserva
el control Eloquent de infraestructura activa. Nombre obligatorio (150), pedido
opcional (80), inicio requerido, fin opcional >= inicio, frecuencia requerida del
enum y notas opcionales. Sin unicidad de nombre/pedido. La página admite solo esos
atributos y fija status=planned, ignorando cualquier estado inyectado.

Edición: Cliente/Planta y estado se muestran con TextEntry; no son entradas
editables. La lista explícita de atributos permitidos al guardar contiene solo
nombre, pedido, fechas, periodicidad y notas. Campos plant_id/status inyectados
se descartan y no modifican el registro. Se permiten correcciones bajo Cliente o
Planta inactivos, conservando propietario e histórico. Esta protección corresponde
al Resource; no agrega una prohibición global de reasignación al modelo Eloquent.

Listado: Cliente, Planta, nombre, pedido, fechas, frecuencia y estado; búsqueda por
nombre/pedido; filtros por Cliente, Planta, frecuencia y estado; fecha inicial
ordenable, descendente por defecto. Consulta con carga anticipada plant.client.
No hay acciones de eliminación, restauración, duplicación ni cambio de estado.

Control administrativo mediante MaintenanceServicePolicy: roles Administrador o
Jefe de supervisores y permisos existentes service.view/service.manage, con nombres
completos documentados en decisiones técnicas. Supervisor sin acceso al catálogo.
No se implementa todavía consulta por asignación vigente.

Cambiar fechas/frecuencia no genera ni altera Periodos o relaciones. Cuando existan
Periodos operativos se necesitan reglas adicionales para esas modificaciones.
Quincenas de 15 días desde start_date se implementarán en MV-029/MV-030; none no
elimina la futura obligación de Periodo vigente. MV-024 y siguientes siguen fuera
de este bloque; MV-018 continúa pendiente de autorización corporativa de GCS.

## MV-026 — implementación de asignaciones Supervisor–Servicio — 2026-11-06

La decisión funcional aprobada el 2026-11-06 implementa `maintenance_service_supervisors` como entidad histórica intermedia entre `users` y `maintenance_services`. La asignación conserva `maintenance_service_id`, `user_id`, `start_date`, `end_date` nullable, `active` con valor predeterminado `true` y timestamps. Ambas claves foráneas usan `ON DELETE RESTRICT`; no existe `plant_id`, `client_id`, cascada ni restricción UNIQUE.

La vigencia usa fechas inclusivas: un intervalo de un día es válido, `end_date` puede ser NULL y solo se rechaza un fin anterior al inicio. Se permiten asignaciones simultáneas entre Servicios distintos y también registros históricos repetidos o superpuestos del mismo par, porque MV-025 no aprobó una regla de exclusión. `active=false` deshabilita la asignación sin borrar ni reescribir sus fechas.

El modelo `MaintenanceServiceSupervisor` expone `service()` y `supervisor()` como `BelongsTo`; `MaintenanceService::supervisorAssignments()` y `User::maintenanceServiceAssignments()` son `HasMany`. Al crear, y al cambiar `user_id`, se valida que el usuario tenga el rol Spatie `Supervisor` en el guard `web`; el modelo no concede roles, no cambia el estado del Servicio y no añade autorización operativa. La eliminación Eloquent de una asignación se bloquea para conservar histórico; las FKs también protegen el histórico ante borrados directos.

Los índices compuestos `(maintenance_service_id, active, start_date, end_date)` y `(user_id, active, start_date, end_date)` soportan consultas futuras por Servicio o Supervisor, estado y vigencia. No se añadieron índices simples redundantes ni se intentó expresar solapamiento temporal con UNIQUE.

La validación vive en eventos Eloquent. Actualizaciones SQL directas, `update()` masivo de query builder y otros caminos que omitan eventos pueden saltársela; las interfaces futuras deberán validar en servidor. Las pruebas usan SQLite aislada con claves foráneas activas; esto verifica relaciones y reglas de dominio, pero no sustituye una comprobación MariaDB de índices, bloqueo concurrente o diferencias del motor.

MV-027/MV-028 queda a cargo de Policy, scopes e interfaz de gestión y del acceso operativo por asignación vigente. Se mantienen pendientes de MV-025: contención con las fechas del Servicio, reglas para estados `planned/completed/cancelled`, solapamientos del mismo par con motivo o rechazo, auditoría adicional, pérdida posterior del rol y precedencia entre `active` y `end_date`. MV-029/MV-030 implementará Periodos; no se generan periodos en MV-026.
## MV-025 — diseño de asignaciones Supervisor–Servicio — 2026-11-06

Diseño documental para revisión. No crea migración, modelo, Resource, Policy ni datos. Fuentes contrastadas: documentación funcional v1.1, RN-001, RC-002/003/029/032/034/035 y decisiones MV-022…MV-024.

### Entidad propuesta

`MaintenanceServiceSupervisor` representa un intervalo de asignación de un `User` con rol Supervisor a un `MaintenanceService`. No es una relación permanente con Plant; la Planta y el Cliente se obtienen por el Servicio.

```mermaid
erDiagram
    User ||--o{ MaintenanceServiceSupervisor : recibe
    MaintenanceService ||--o{ MaintenanceServiceSupervisor : asigna
    Plant ||--o{ MaintenanceService : contiene
    Client ||--o{ Plant : contiene
```

| Atributo | Tipo propuesto | NULL/default | Restricción |
|---|---|---|---|
| `id` | BIGINT UNSIGNED, PK autoincremental | No | Identidad histórica |
| `maintenance_service_id` | BIGINT UNSIGNED, FK | No | `ON DELETE RESTRICT` |
| `user_id` | BIGINT UNSIGNED, FK | No | `ON DELETE RESTRICT`; usuario con rol Supervisor al crear |
| `start_date` | DATE | No | Inicio inclusivo |
| `end_date` | DATE | Sí | Fin inclusivo; NULL sin fin definido |
| `active` | BOOLEAN | No, `true` | Habilitación administrativa, sin borrar historia |
| `created_at` / `updated_at` | TIMESTAMP | Sí | Timestamps convencionales Laravel |

Las relaciones futuras serían `MaintenanceService::supervisorAssignments()` y `User::maintenanceServiceAssignments()`, ambas `HasMany`, y la asignación tendría `belongsTo` tipados a Servicio y User. Si se requiere navegación N:M, podrán añadirse `belongsToMany()->using(MaintenanceServiceSupervisor::class)` con campos de pivote. La elección entre modelo intermedio completo y pivote enriquecido queda para MV-026; PK propia, `active` y auditoría favorecen el modelo intermedio.

### Vigencia, estados y restricciones

- `start_date` es obligatorio; `end_date` es opcional y no puede ser anterior. Ambos extremos son inclusivos; un día es válido y no se exige fecha futura.
- Una asignación vigente en `d` cumple `active = true`, `start_date <= d` y (`end_date IS NULL OR d <= end_date`). La fecha de consulta debe ser explícita en la futura Policy/Scope.
- Se permiten asignaciones simultáneas en distintos Servicios, Plantas y Clientes. No habrá exclusividad por usuario, Planta, Cliente, día o intervalo.
- Se permiten intervalos consecutivos del mismo Supervisor y Servicio; el intervalo anterior se conserva.
- Propuesta pendiente: detectar en aplicación solapamientos del mismo par `(maintenance_service_id, user_id)` para evitar duplicidad accidental, pero permitirlos si tienen significado operativo justificado. MariaDB no expresa intervalos inclusivos mediante UNIQUE simple.
- Índices propuestos: FK individuales y compuestos `(user_id, active, start_date, end_date)` y `(maintenance_service_id, active, start_date, end_date)`. No crear UNIQUE temporal sin aprobación.
- `active = false` deshabilita administrativamente sin reescribir fechas. Finalizar con `end_date` y desactivar son operaciones distintas; su precedencia queda pendiente.

### Servicio y asignación

| Servicio | Asignación activa y vigente | Resultado operativo propuesto |
|---|---|---|
| `planned` | Sí | Preparación/consulta administrativa; no captura de ejecución |
| `active` | Sí | Consulta y captura futura, con permisos y Periodo vigente |
| `completed` o `cancelled` | Sí | Historia conservada; no nueva captura |
| cualquier estado | No vigente o `active=false` | Sin autorización operativa |

La habilitación futura requiere Servicio `active`, asignación activa y vigente, usuario autenticado con rol Supervisor y, cuando aplique, Periodo vigente. No se modifica MV-024 ni se cierran asignaciones automáticamente al completar/cancelar.

### Seguridad e interfaz futura

Administrador y Jefe podrán gestionar asignaciones e historial; solo se seleccionarán usuarios con rol Supervisor. El Supervisor no se asigna a sí mismo ni modifica sus vigencias. `user_id` y `maintenance_service_id` se validarán en servidor y con Policy; ocultar un selector no protege Livewire ni URL.

Para operación, una sola asignación vigente permite acceso directo; varias permiten elegir entre Servicios; ninguna impide captura. Toda consulta por ID debe aplicar el mismo alcance. `order_number` no participa.

### Casos A–J

| Caso | Resultado esperado | Regla o pendiente |
|---|---|---|
| A — un Supervisor, un Servicio | Acceso durante fechas inclusivas si Servicio activo y Periodo vigente | RN-001/RC-003; MV-027/028 |
| B — un Supervisor, varios Servicios | Servicios de Plantas distintas pueden coexistir | No exclusividad aprobada |
| C — varios Supervisores, un Servicio | Cada asignación se evalúa independientemente | Sin límite aprobado |
| D — cambio por lluvia | Se conserva la asignación original y se registra/use otra | No borrar ni desactivar automáticamente |
| E — consecutivas | Intervalos separados del mismo par son válidos | Solapamiento accidental pendiente |
| F — superpuestas | Servicios distintos pueden solaparse para el mismo Supervisor | RN-001 |
| G — finalización/cancelación | Se conserva asignación; no autoriza nueva captura | Sin cierre automático |
| H — sin asignaciones | Autenticado, pero sin Servicio operativo | UX pendiente MV-027 |
| I — URL directa ajena | Denegación por Policy/Scope antes de devolver registro | RC-003/035 |
| J — corrección histórica | Corregir fechas conservando identidad y trazabilidad | Auditoría y límites pendientes |

No se implementan estos escenarios en MV-025. Creación, edición, desactivación, autorización y pruebas corresponden a MV-026…MV-028.

## MV-027 — métodos de alcance, sin cambio de esquema — 2026-11-10

- `MaintenanceServiceSupervisor::currentFor(User)`: scope local con usuario, habilitación y fechas inclusivas calculadas en la zona de la aplicación (UTC). Agrupa el OR del fin nulo; usa comparaciones de fecha para que el cast `date` de Eloquent funcione también con SQLite, donde puede persistirse con hora. No acepta una fecha externa.
- `MaintenanceService::visibleTo(?User)`: scope local explícito con permiso/rol y precedencia administrativa; `whereHas` evita duplicados y exige todas las condiciones sobre la misma asignación. Invitado o usuario sin acceso obtiene consulta vacía.
- `MaintenanceService::acceptsNewOperations()`: consulta el estado persistido `active` y Cliente activo. No consulta las fechas del Servicio ni altera asignaciones, Servicio o infraestructura.
- `MaintenanceServicePolicy::operate(User, Service, string $permission)`: precondición de permiso específico, alcance y estado operativo. El permiso lo decide el código servidor; los futuros módulos deben agregar sus reglas particulares y Periodo vigente.

Se conservan columnas, FKs, índices y relaciones de MV-026. Continúan admitidos múltiples Supervisores, Servicios simultáneos y asignaciones superpuestas del mismo par. La consulta de histórico tras vencimiento no tiene excepción autorizada. Esta sección sustituye las propuestas previas de MV-025 únicamente en materia de autorización de consulta/operación; no implementa administración de asignaciones.

## MV-029 — Periodos de Servicio implementados — 2026-11-10

Fuentes contrastadas: documentación funcional v1.1 §3.1 (corte operativo), §7, página impresa 12 (`maintenance_periods`), §8.1 (relaciones), §13 (estados), RN-003/RN-014 y reglas originales RC-013/RC-022/RC-030/RC-032. Solicitud de implementación MV-029 y aclaración del responsable en esta conversación: fin ≥ inicio; un día admitido para no quincenales; duración/anclaje/continuidad quincenal se implementan al abrir en MV-030.

El Periodo es el corte operativo de **un Servicio**, referencia futura para actividades, hallazgos, inventario congelado y un reporte por periodo. No representa la duración del Servicio ni una asignación de Supervisor. Un Servicio tiene varios Periodos y asignaciones independientes; cambiar de Supervisor no divide ni redefine cortes. RN-014 requiere conservar el corte cerrado para el futuro arrastre al siguiente del mismo Servicio/Planta, pero no se implementa inventario ni transferencia.

### Estructura física

Se conserva el nombre explícito de la fuente **`maintenance_periods`**, frente al candidato `maintenance_service_periods`. El modelo convencional correspondiente es `App\Models\MaintenancePeriod`.

| Columna | Tipo y obligatoriedad | Fundamento |
|---|---|---|
| `id` | BIGINT UNSIGNED PK autoincremental | PK de fuente y convención técnica |
| `maintenance_service_id` | BIGINT UNSIGNED NOT NULL, FK restrictiva | Servicio obligatorio, sin duplicar Planta/Cliente |
| `start_date` | DATE NOT NULL | Inicio del corte |
| `end_date` | DATE NOT NULL | Fin del corte; la fuente no lo declara nullable |
| `status` | VARCHAR(20) NOT NULL, sin default | Valores documentados: open/submitted/changes_requested/approved/closed |
| `created_by` | BIGINT UNSIGNED NOT NULL, FK users restrictiva | Creador explícito en fuente; no es asignación de Supervisor |
| `submitted_at` | DATETIME NULL | Envío documentado |
| `approved_at` | DATETIME NULL | Aprobación documentada |
| `closed_at` | DATETIME NULL | Cierre documentado |
| `created_at`, `updated_at` | TIMESTAMP NULL | Convención `timestamps()` expresamente incluida en MV-029 |

Migración: `2026_11_11_002315_create_maintenance_periods_table.php`. Su timestamp corresponde a UTC del generador Artisan; la fecha de esta bitácora usa America/Monterrey. No se modifican migraciones previas. FKs nombradas `mp_service_fk` y `mp_creator_fk`, ambas `ON DELETE RESTRICT`; MariaDB proporciona índices de soporte. Sin UNIQUE temporal, número, secuencia, nombre, folio, observaciones, active, softDeletes ni columnas de actores adicionales. No se agregan índices redundantes/especulativos; SQLite no acredita el rendimiento de los índices MariaDB.

### Modelo y fronteras

- `MaintenancePeriod::service(): BelongsTo`, `MaintenanceService::periods(): HasMany` y `MaintenancePeriod::creator(): BelongsTo`. Sin relaciones a módulos inexistentes ni scopes globales.
- Fillable explícito, fechas `date`, auditoría `datetime`, estado enum string `MaintenancePeriodStatus` (Open, Submitted, ChangesRequested, Approved, Closed). Sin valor inicial automático: el escritor debe proporcionar status; la factory usa Open como fixture.
- `saving` valida Servicio/creador existentes, fechas obligatorias y válidas, `end_date >= start_date`, estado perteneciente al enum y auditoría opcional con fechas válidas. No toma automáticamente usuario/fecha de autenticación ni completa hitos según estado.
- `deleting` rechaza la eliminación Eloquent de cualquier Periodo para conservar histórico, coherente con Servicios/asignaciones. Las FKs impiden borrar Servicio/creador referenciados. Borrados masivos, SQL directo y eventos omitidos pueden eludir el callback del Periodo; no hay trigger que prohíba borrar la fila hija.
- NOT NULL y FKs son garantías físicas. Orden de fechas, existencia comprobada anticipadamente, dominio del estado y coherencia de atributos son validaciones Eloquent; no se agregaron CHECKs. Los casts de entradas inválidas pueden lanzar excepción antes del callback: los futuros formularios deben validar antes de asignar.
- `MaintenancePeriodFactory` permite `for($service, 'service')`, `for($user, 'creator')` y atributos explícitos de fechas/estado/hitos. Base determinista: 05–11/11/2026, Open e hitos nulos; no calcula calendarios ni interpreta la frecuencia del Servicio.

### Reglas de fechas y pendientes

| Tema | Situación efectiva |
|---|---|
| Fin anterior / igual / posterior | Anterior rechazado; igualdad admitida como validación estructural, probada para no quincenal; posterior admitido |
| Inclusión de extremos | Quincena: ambos incluidos por decisión del 04/11; no se calcula duración de otros cortes en MV-029 |
| Periodo abierto | Estado Open admitido; `end_date = NULL` rechazado por esquema fuente |
| Quincenas | Sigue aprobada la duración de 15 días desde inicio del Servicio; validación de duración/anclaje/continuidad expresamente diferida a apertura MV-030 por el responsable |
| Solapamientos y duplicados del mismo Servicio | Sin validación/UNIQUE nuevos; definición funcional general pendiente, ausencia de restricción no equivale a aprobación |
| Contigüidad y huecos | Quincenal aprobado: siguiente comienza al día posterior al anterior; aplicación MV-030. Reglas generales pendientes |
| Rango del Servicio | Sin contención implementada; último parcial y fechas fuera del rango pendientes |
| Numeración/unicidad | No hay número/folio de Periodo aprobado. El futuro folio pertenece al corte/reporte; no se implementa |
| Correcciones | Se revalidan campos y orden básico; límites por estado, trazabilidad y efectos retroactivos pendientes |
| Estado del Servicio | No hay bloqueo adicional en este modelo de persistencia; reglas de apertura/operación se aplicarán en su flujo autorizado. Esto no autoriza capturas en planned/completed/cancelled |

No se crean, cierran, recalculan ni eliminan Periodos automáticamente al cambiar Servicio o asignaciones. Cambios posteriores de periodicidad, cortes semanales/mensuales, `none` y último parcial siguen pendientes. El modelo no ejecuta el flujo RC-030: almacenar estados/hitos no equivale a validar transiciones o implementar apertura/cierre.

## MV-030 — comportamiento sobre el esquema de Periodos — 2026-11-11

No cambia la migración MV-029 ni agrega columnas/índices. `MaintenancePeriodLifecycle` abre con estado Open, creador autenticado y fechas validadas; cierra únicamente Approved → Closed con `closed_at` y `updated_at`, conservando la identidad y los demás hitos. Los solapamientos, vigencia, duración/anclaje/continuidad quincenales se validan en la operación bajo bloqueo del Servicio, no con una restricción SQL sobre intervalos.

Las frecuencias weekly/monthly/none admiten fechas manuales y huecos dentro de vigencia. Biweekly exige 15 días inclusivos y secuencia desde el inicio del Servicio. Último parcial y correcciones históricas siguen pendientes. `performUpdate` impide persistir cambios en filas Closed incluso desde objetos antiguos, leyendo el estado actual con lock. El borrado Eloquent y las FKs restrictivas de MV-029 se conservan. SQL directo y escrituras masivas no ejecutan estas validaciones; no deben usarse como frontera de operaciones funcionales.

## MV-031 — `maintenance_activity_categories` — 2026-11-11

| Columna | Tipo | Regla |
|---|---|---|
| `id` | BIGINT UNSIGNED | PK |
| `name` | VARCHAR(100) | Obligatorio, único global, espacios exteriores normalizados |
| `description` | TEXT NULL | Opcional |
| `active` | BOOLEAN DEFAULT TRUE | Inactividad lógica; no elimina histórico |
| `sort_order` | UNSIGNED INT DEFAULT 0 | Entero no negativo para orden estable |
| `created_at`, `updated_at` | TIMESTAMP NULL | Timestamps convencionales |

Modelo: `App\Models\MaintenanceActivityCategory`; factory solo para pruebas. La Policy usa permisos separados de catálogo. El Resource consulta activos ordenados para Supervisores, permite gestión administrativa a Administrador/Jefe y no expone eliminación. No existe FK todavía porque las actividades/tipos/programas se implementarán en módulos posteriores; no se inventa una relación global con Servicios o Periodos.

## MV-032 — conceptos, subopciones y unidades — 2026-11-11

| Tabla | Campos principales | Restricciones |
|---|---|---|
| `maintenance_activity_concepts` | `maintenance_activity_category_id`, `code` VARCHAR(30) nullable, `maintenance_unit_id` nullable, `name` VARCHAR(160), `description`, `active`, `sort_order` | FK restrictiva a categoría y unidad; UNIQUE(categoría, nombre); índice no único de código |
| `maintenance_activity_suboptions` | `maintenance_activity_concept_id`, `name` VARCHAR(160), `description`, `active`, `sort_order` | FK restrictiva a concepto; UNIQUE(concepto, nombre) |
| `maintenance_units` | `name` VARCHAR(100), `symbol` VARCHAR(20), `description`, `active`, `sort_order` | UNIQUE(name), UNIQUE(symbol) |

Los tres modelos tienen timestamps, cast booleano/entero y callback de validación. La consulta operativa usa scopes `activeOrdered`; Concept y Suboption requieren además categoría/concepto y categoría activos. MV-032-A añade al concepto el código oficial textual opcional y una FK opcional hacia la unidad predeterminada. El código conserva ceros significativos y no tiene UNIQUE, porque no fue posible comprobar la regla de unicidad en el formato oficial ausente. La FK usa `RESTRICT`; una unidad inactiva puede permanecer ligada a un concepto histórico, pero no acepta nuevas asignaciones. Ubicación y comportamiento de inventario siguen fuera de alcance.

## MV-034 — programa general por Servicio — 2026-11-17

La solicitud MV-034 sustituye para esta entrega la propuesta conceptual inicial
`maintenance_programs/items → period_id`: se implementa
`maintenance_work_program_items → maintenance_service_id`. No existía tabla de
programa en el código ni en la inspección de esquema MariaDB. Se elige la alternativa
B, partidas directas, porque el encabezado no tendría atributos propios aprobados.
Un programa vacío es un Servicio sin partidas; no se crean filas automáticamente.

- PK `id`; FKs obligatorias de Servicio, concepto y unidad; subopción opcional.
- `quantity DECIMAL(12,2)`, mayor que cero, máximo 9.999.999.999,99; no redondear
  entradas con más de dos decimales. Una unidad «servicio» utiliza una cantidad
  positiva; cero no representa trabajo previsto en esta base.
- Ubicación opcional mediante una sola FK entre `track_id`, `track_section_id`
  y `track_switch_id`. El tramo conserva la vía a través de su relación Core,
  sin duplicarla. Se verifica Planta y actividad del elemento/cadena para nuevas
  selecciones. Las tres referencias nulas significan **por definir**, no una
  clasificación aprobada de trabajo general de planta.
- `notes` nullable (límite de aplicación 5.000 caracteres), `sort_order` entero
  entre 0 y 2.147.483.647; orden predeterminado por orden e ID.
- `created_by`, `updated_by` obligatorios hacia User y timestamps. Servicio y
  creador inmutables; actor establecido por la operación de servidor.
- Texto histórico mínimo: `concept_code` nullable(30), `concept_name`(160),
  `suboption_name` nullable(160), `unit_name`(100), `unit_symbol`(20). Se capturan
  al seleccionar cada referencia, se conservan al editar otros campos y solo
  se sustituyen cuando cambia esa referencia. No son versiones del programa.
- FKs restrictivas; índice `(maintenance_service_id, sort_order, id)`. Sin
  cascadas, borrado físico desde la aplicación ni columnas de ejecución.

Modelo `MaintenanceWorkProgramItem`: relaciones service/concept/suboption/unit,
track/section/trackSwitch, creator/updater. `MaintenanceService::workProgramItems`
permite reutilizar un concepto en varios Servicios sin compartir partidas.
Validaciones estructurales en eventos del modelo; autorización y transacción en
`MaintenanceWorkProgram::save`. SQL directo/actualizaciones masivas no ejecutan
estas validaciones de aplicación. No hay CHECKs ni triggers adicionales.

No se incorpora FK a Periodo ni fecha prevista: la distribución temporal,
reprogramación, estados/aprobación y vínculo futuro uno-a-muchos con ejecución
quedan pendientes. No se modifica el ciclo de MV-030. La futura captura debe
conservar sus propios valores históricos y definir cuándo se congela o versiona
una partida utilizada; no debe leer etiquetas o cantidades mutables como si
fueran el histórico de ejecución.

### MV-036 — encabezado, cancelación e historial

`maintenance_work_programs` tiene estado, revisión y datos de activación/cierre por
Servicio. Las partidas añaden `planned/cancelled` y datos de cancelación;
`maintenance_work_program_events` preserva antes/después, motivo, actor y fecha.
La migración crea encabezados Borrador para partidas existentes sin inventar historial.

## MV-040 — actividades operativas y avances

maintenance_activities representa el trabajo lógico ejecutado por Servicio y puede referenciar opcionalmente una partida de programa. Una partida puede originar varias actividades independientes. Conserva referencias históricas de concepto, unidad, ubicación, revisión, cantidad planeada y `program_snapshot`, sin usar esta última como ejecución ni reescribirla al reprogramar o cancelar la partida. `origin` se deriva de esa relación: `programmed` con partida y `unprogrammed` sin ella. En este último caso `deviation_reason` conserva la justificación obligatoria; para una actividad programada permanece nulo. `status` admite `pending` para históricos, `in_progress` para trabajo con continuación y `completed` para trabajo confirmado; `started_at` y `completed_at` registran las transiciones nuevas sin modificar registros históricos. maintenance_activity_progresses registra cada avance fechado con su Periodo, cantidad, capturista y observaciones; una actividad admite varios avances, incluso en distintos Periodos abiertos del mismo Servicio. Cada alta de avance queda trazada por maintenance_activity_events, sin alterar la actividad, sus snapshots ni cantidades planeadas. Las FKs son restrictivas; la coherencia entre Servicio, partida y Periodo se valida por modelo y deberá revalidarse en la capa operativa. La actividad completada todavía no requiere evidencia: esa obligación y su almacenamiento pertenecen a MV-053.

### MV-041-R — renglón operativo

El renglón diario del reporte se representa por `maintenance_activity_progresses`: fecha, cantidad real y Periodo. `maintenance_activities` conserva la identidad, contexto y snapshots; puede no tener partida para trabajo no programado, usando los catálogos existentes. El esquema actual no representa varias ubicaciones en un mismo renglón ni material/inventario; esas decisiones no se inventan en esta fase.

## MV-047 — evidencias fotográficas

`maintenance_activity_evidences` conserva una fotografía por fila mediante las FKs restrictivas `maintenance_activity_id`, `maintenance_activity_progress_id` y `uploaded_by`. Servicio, Planta, Periodo y fecha se resuelven desde la actividad y su avance: no se duplican. Conserva `disk`, ruta relativa, nombre original, MIME declarado, tamaño, dimensiones opcionales y orden; no almacena BLOB, base64 ni URL pública. MV-048 validará el contenido real del archivo antes de persistir ese MIME. La aplicación valida que el avance pertenezca a la actividad y que la ruta esté dentro del prefijo interno de ese avance; la base protege las referencias y la combinación única `(disk, path)` impide asociar el mismo objeto a dos evidencias.

La ruta se construye en servidor como `maintenance/services/{service_id}/activities/{activity_id}/progress/{progress_id}/{uuid}.webp`. El disk por fila permite conservar objetos existentes si el predeterminado cambia de `local` privado a `gcs`; no migra archivos. MV-048 admite JPEG, PNG y WebP de hasta 10 MiB, con máximo de dos evidencias por avance y cuatro por actividad; valida ambos contadores bajo bloqueo de la actividad antes de almacenar el lote. Desde MV-049, `width`, `height`, `size_bytes` y `mime_type` corresponden al archivo definitivo. Desde MV-050, las evidencias nuevas se normalizan y convierten a WebP antes de persistir, conservan su tamaño final y tienen `thumbnail_path` nullable para una miniatura WebP privada en la misma ruta con sufijo `-thumb`; no se conserva el original. El campo nullable preserva las filas históricas, que siguen leyéndose por la ruta principal. Las evidencias se leen exclusivamente por rutas autenticadas que autorizan la actividad y transmiten el archivo privado del disk registrado. No se implementan selección para PDF, sustitución o borrado. La evidencia todavía no condiciona el cierre de una actividad: esa regla permanece en MV-053.

FIX-MV-048-01 no modifica el esquema: permite crear filas de evidencia opcionales en la misma operación que una actividad y su primer avance, o que un avance posterior. La relación siempre se resuelve en servidor desde el avance recién creado; nunca se acepta desde el formulario un identificador de avance para la captura inicial. Si el lote de evidencia falla, la transacción revierte la actividad o avance nuevos y la compensación elimina sólo sus archivos definitivos nuevos.

## MV-054 — hallazgos y fecha de detección — 2026-12-02

`maintenance_findings` registra una condición observada, no una actividad ni un
avance. Contiene `maintenance_service_id`, `maintenance_period_id`, `detected_at`
de tipo `DATE`, `description`, `created_by`, timestamps y referencias opcionales
`track_id`, `track_section_id` y `track_switch_id`. `created_at` representa la
captura en el sistema; nunca sustituye `detected_at` ni se actualiza al corregir la
descripción.

Servicio, Periodo y capturista son obligatorios y tienen FKs `RESTRICT`. RN-003
se materializa exigiendo que el Periodo pertenezca al mismo Servicio y que la fecha
de detección esté dentro de ese corte; no se crea ningún Periodo automáticamente.
Los índices `(maintenance_service_id, detected_at)` y
`(maintenance_period_id, detected_at)` atienden las consultas por Servicio o
Periodo ordenadas por detección. Los modelos no permiten eliminar un hallazgo y
las FKs conservan sus referencias históricas.

La ubicación todavía no es obligatoria para todo hallazgo. Cuando se registra,
debe ser exclusivamente una Vía con su Tramo, ambos de la Planta del Servicio, o
un Cambio de esa Planta. No se guarda `plant_id` porque se deriva del Servicio.
No hay prioridad, severidad, estado, atención, actividad correctiva, fotografías,
inventario ni relación con el Programa.

### MV-055 — formulario básico de hallazgos

La captura se realiza desde la relación `findings` del Servicio autorizado. El
formulario no recibe ni persiste desde el navegador el Servicio ni `created_by`:
ambos se resuelven en el servidor. Sólo ofrece Periodos `open` del Servicio; el
servidor vuelve a exigir que el Periodo coincida con el Servicio, contenga
`detected_at` y no esté cerrado. La ubicación es opcional y, si se informa, sólo
acepta Vía con Tramo activos o Cambio activo de la Planta del Servicio.

La consulta se carga con Periodo, capturista y ubicación para evitar consultas por
fila y se ordena por `detected_at DESC, id DESC`. MV-055 no altera la tabla ni
añade campos de atención, estado, fotografías o resolución.

### MV-056 — evidencias fotográficas de hallazgos

`maintenance_finding_evidences` conserva una imagen por fila con FK restrictiva a
`maintenance_findings` y a `users.uploaded_by`. Guarda disk, rutas relativas
privadas principal y miniatura, nombre original, MIME final WebP, dimensiones,
tamaño y orden. La combinación `(disk, path)` es única y la tabla se consulta por
hallazgo y orden. No contiene binarios, URLs públicas ni referencia a actividades.

Las rutas son `maintenance/services/{service_id}/findings/{finding_id}/{uuid}.webp`
y su miniatura `-thumb.webp`. El máximo provisional configurable es dos imágenes
por hallazgo. Las FKs y el modelo rechazan borrado; la carga valida el límite bajo
bloqueo y compensa sólo los archivos nuevos si falla la transacción.

### MV-042 — ubicación real

Toda actividad diaria nueva debe conservar un `track_section_id` junto con su Vía derivada, o un `track_switch_id`; ninguna referencia representa una lista. Un Tramo determina su Vía por `track_sections.track_id`, sin duplicar esa relación en `maintenance_activities`. No se permite la captura general ni sin ubicación; los registros históricos existentes no se modifican. Los nombres históricos de ubicación ya existentes se conservan en la actividad.

### MV-064-A — levantamiento físico inicial

`inventory_liftings` conserva un único encabezado por Servicio, actor creador,
fecha del conteo, observaciones, estado, revisión y contador de versión del
borrador. `inventory_lifting_lines` registra material global, cantidad física
`DECIMAL(14,3)`, observaciones y snapshots de código, descripción, N/R, grupo,
unidad y símbolo al enviar. La unicidad por `(inventory_lifting_id, revision,
material_id)` impide duplicados dentro de una revisión; el valor cero es válido y
la ausencia de línea no equivale a cero. `inventory_lifting_events` conserva el
actor y fecha técnica del evento `submitted`, único por revisión. Las FKs
restringen borrado y actualización; los modelos impiden edición ordinaria tras
el envío.

El formulario admite partidas repetidas durante el conteo; la capa de dominio
las consolida por Material mediante suma decimal exacta antes de guardar una
línea por material/revisión. Observaciones no vacías se concatenan en orden de
captura, separadas por salto de línea. La suma no incorpora el valor previamente
persistido y rechaza exceder `DECIMAL(14,3)`; la unicidad física no se elimina.

El Servicio no duplica Planta. Los modelos relacionan el levantamiento con
Servicio, líneas con Material y eventos con Usuario. Captura usa materiales
globales activos sin requerir `plant_materials`; guardar o enviar no crea ni
modifica habilitaciones, saldos, movimientos o Periodos.

### MV-064-B — revisión versionada del levantamiento

Sin cambios físicos de esquema, `inventory_lifting_events` conserva por revisión
los eventos `submitted`, `changes_requested`, `revision_opened` y `approved`, con
actor, fecha y comentario cuando corresponde. La unicidad existente por
levantamiento/revisión/evento permite repetir el mismo tipo en otra revisión. Una
devolución no altera las líneas enviadas; la nueva revisión copia cantidades,
observaciones y snapshots, y el guardado reemplaza exclusivamente las líneas de
esa revisión editable. Las anteriores permanecen inmutables.

El estado `approved` congela el encabezado y sus líneas. El flujo de aprobación
no inserta en `inventory_movements` o `service_material_balances`, no habilita
materiales en la Planta y no crea snapshots de Periodo. La futura materialización
inicial sigue pendiente de MV-064-C.

### MV-064-C — materialización del inventario inicial aprobado

Cada movimiento `initial` referencia obligatoriamente una línea de la revisión
vigente aprobada mediante `inventory_lifting_line_id`. La FK es nullable para
conservar movimientos ordinarios y su índice único impide materializar la misma
línea más de una vez. El saldo se identifica por `(maintenance_service_id,
material_id)`; N/R son materiales distintos y cada Servicio conserva su propio
saldo, sin copiar saldos entre Servicios.

La aplicación usa sólo las líneas de la revisión aprobada actual, su cantidad
exacta `DECIMAL(14,3)` y la fecha del conteo como fecha efectiva. Crea un movimiento
por línea y actualiza el saldo dentro de una transacción. Exige el primer Periodo
del Servicio abierto e iniciado con el Servicio;
no crea Periodos ni sobrescribe balances/movimientos previos. Una aplicación
completa y consistente se reconoce como ya aplicada; cualquier aplicación parcial
o discrepancia bloquea la operación. El permiso
`maintenance.inventory.lifting.materialize` corresponde a Administrador y Jefe.

### MV-067 — control de concurrencia (sin cambios de esquema)

No se agregan tablas, columnas, índices ni permisos. Las escrituras bloquean la fila
del Servicio dentro de la transacción y, para entradas/salidas, el saldo único por
`(maintenance_service_id, material_id)` antes de leer su cantidad. Las capturas con
varios materiales adquieren sus bloqueos en orden de `material_id`; materialización
usa la misma secuencia determinística y mantiene única la referencia de cada
`inventory_lifting_line_id`. Movimiento y saldo se escriben juntos.

La aplicación inicial es repetible por línea aprobada. `entry` y `exit` no tienen
clave de idempotencia: solicitudes reenviadas no pueden distinguirse de movimientos
legítimos que casualmente comparten datos. No se deduplican por material, fecha o
cantidad. El bloqueo de filas y orden de locks se deben validar sobre MariaDB/InnoDB;
las pruebas SQLite no demuestran esas propiedades del motor.

### MV-068 — cantidades no negativas (sin cambios de esquema)

`service_material_balances.quantity` y `inventory_movements.quantity`,
`balance_before` y `balance_after` permanecen `DECIMAL(14,3) UNSIGNED`. El modelo de
saldo y el de movimiento validan no negatividad y rango con `BigDecimal`; las
operaciones de salida calculan bajo bloqueo y no permiten que el resultado sea
menor que cero. La migración no se modifica ni se agrega una restricción redundante.
La prueba de escritura negativa mediante SQL directo se ejecuta únicamente en
MariaDB aislada; SQLite no puede acreditar la restricción física `UNSIGNED`.

### MV-069 — ajustes (sin cambios de esquema)

Los ajustes reutilizan `inventory_movements` y `service_material_balances`; no se
agregan columnas ni tablas. `adjustment_in` y `adjustment_out` guardan una cantidad
positiva exacta de hasta tres decimales, saldo previo/posterior, Periodo, fecha
efectiva, actor y motivo obligatorio. `maintenance_activity_id` y
`inventory_lifting_line_id` son nulos. El cálculo y la actualización del saldo
existente son atómicos y están acotados al Servicio y Material indicados. Los
movimientos permanecen inmutables; una corrección se expresa con un movimiento
compensatorio nuevo. No existe clave persistente de idempotencia para distinguir
un reenvío de dos ajustes legítimos idénticos; no se deduplican por heurística.

### MV-070 — movimientos de recobro ligados a actividad

Sin cambios de esquema. Cada captura puede generar salidas `exit` para materiales
N y entradas `entry` para materiales R dentro de `inventory_movements`. Ambos
referencian el mismo `service_material_balance_id` del Servicio y material
capturados, el Periodo resuelto por fecha y el actor. El `maintenance_activity_id`
se guarda tanto para salida como para recobro; `reason` conserva las
observaciones. Las cantidades siguen siendo positivas y exactas a tres
decimales; N/R no se mezclan ni se compensan automáticamente.

FIX-MV-070-01 conserva el esquema: si el material R activo no tiene una fila
en `service_material_balances`, el primer recobro ligado a actividad crea una
fila operativa desde `0.000` después de verificar el inventario inicial aplicado.
El movimiento es `entry`, no `initial`, y la clave única Servicio/Material
previene duplicados. Las entradas generales MV-065 no crean saldos faltantes.

La entrada ligada a actividad valida `MaterialType::Recobro` y material global
activo. Con inventario inicial aplicado, si no hay fila de
saldo propio, FIX-MV-070-01 la crea en `0.000` en la transacción y registra la
entrada; un saldo existente de cero también admite entrada. Las entradas generales
MV-065 también pueden crear el primer saldo después de la barrera de inventario
inicial. Los movimientos son inmutables. La
transacción de captura revierte actividad/avance/evento y cualquier movimiento
previo si una operación posterior falla. La garantía real de locks/concurrencia
sigue requiriendo validación MariaDB aislada; SQLite no demuestra el bloqueo
InnoDB.

### MV-071 — instalación sin recobro

La instalación de un faltante no añade estructura: los materiales N o R se
registran en la actividad/avance como consumidos y producen movimientos `exit`
contra el saldo del Servicio. Una lista de recuperados vacía no genera `entry`;
un material clasificado R que se instala desde existencias sigue siendo una
salida. La selección de recobro opcional se reserva a piezas retiradas
reutilizables (sustitución MV-070). Las entradas de recepción MV-065 y los ajustes
autorizados MV-069 conservan sus operaciones y reglas independientes.

## MV-072 — elegibilidad operativa de materiales

La referencia vigente para movimientos es `materials`: sólo se aceptan filas
globalmente activas. No se requiere ni se crea una fila de `plant_materials` al
registrar movimientos. La tabla conserva sus claves, relaciones y habilitaciones
históricas para su uso administrativo/futuro; el cambio no migra ni transforma
registros.

Una primera recepción general N/R puede crear `service_material_balances` desde
`0.000` y registrar `entry`, siempre después de `InventoryInitialMaterializationGuard`,
con Periodo abierto, autorización y transacción. El recobro ligado a actividad
sólo acepta R y conserva su primera entrada desde cero. `exit` y ajustes requieren
saldo existente; `exit` además requiere saldo suficiente. Saldos y movimientos
siguen siendo independientes por Servicio/Material, nunca por Planta.

## MV-074 — inventario materializado por Periodo

`maintenance_period_inventories` guarda un snapshot definitivo único por
Periodo, fecha y actor. `maintenance_period_inventory_lines` guarda una línea
por Material y cabecera, con FKs restrictivas, unicidad
(`maintenance_period_inventory_id`, `material_id`) e índice por Material. No se
duplica el Servicio: se resuelve por `maintenance_period_id`.

Las líneas congelan código, nombre, tipo N/R y unidad (nombre/símbolo), además
de apertura, entradas, salidas, ajustes positivos/negativos y cierre. Apertura
y cierre son `DECIMAL(14,3) UNSIGNED`; los acumulados son `DECIMAL(65,3)
UNSIGNED`. El dominio calcula con `BigDecimal`, rechaza negativos, valida
overflow y verifica `final = initial + entries - exits + adjustment_in -
adjustment_out`. No se persisten grupo, habilitación local ni neto de ajustes.

La consulta provisional sólo opera sobre Periodos abiertos y no escribe. La
materialización sólo acepta un Periodo aprobado, congela los valores una vez,
reutiliza el snapshot en llamadas repetidas y no toca movimientos ni saldos
operativos. Periodos posteriores parten del cierre del anterior del mismo
Servicio; se rechaza saltar cortes previos o una discontinuidad en frecuencias
periódicas. El cierre actual requiere el snapshot si el Servicio tiene
movimientos de inventario. No hay todavía una transición aprobatoria que invoque
automáticamente el servicio; los Periodos históricos cerrados sin snapshot no
se reconstruyen automáticamente.

## MV-080 — reporte único por Periodo: diseño aprobado, no implementado

La identidad operativa es el `maintenance_periods.id` de un Servicio. Cliente y
Planta se derivan de Servicio; la frecuencia define las fechas del corte, no un
reporte adicional. El reporte lógico puede existir sin fila documental hasta el
primer envío. El inventario definitivo se consulta por `MaintenancePeriod::inventory()`
y sus líneas MV-074, no desde `service_material_balances` ni copiando sus líneas.

### Alternativas y decisión

1. Añadir folio, selecciones y archivo al propio Periodo evita una tabla y tiene
   unicidad por identidad. Mezcla datos de operación con metadatos editoriales y
   del documento, y el bloqueo actual del modelo cerrado limita su mantenimiento.
2. **Diseño aprobado:** una única cabecera `maintenance_reports`, con
   FK restrictiva `maintenance_period_id` única. Separa metadatos del documento,
   conserva un solo reporte por Periodo y permite que el Periodo siga siendo la
   única fuente de estado y aprobación. No replica Servicio, Cliente, Planta,
   fechas ni contenido de inventario. Para separar esos metadatos, todavía
   inexistentes, requiere una tabla; ampliar Periodo sigue siendo viable sin
   ella. Esta decisión aprueba el diseño, no crea ni implementa la tabla.

Campos conceptuales de la cabecera: `maintenance_period_id`, folio nullable y
único al asignarse, listas editoriales ordenadas, y disk/ruta privados del PDF
oficial con su huella para detectar sustituciones. `null` en las selecciones
significa revisión no completada; listas vacías explícitas significan que se
eligieron cero elementos. La asignación del folio, el momento exacto del archivo,
tipos, índices y política de integridad requieren diseño de implementación.
No añadir un segundo `status`, ni duplicar `submitted_at` o `approved_at`.

Para el MVP se aprueba guardar en esa cabecera listas JSON ordenadas de IDs de
avances, hallazgos, evidencias de actividad y evidencias de hallazgo. Una lista de
IDs no duplica registros ni archivos y evita tablas de selección para una edición
pequeña; cada tipo tiene su propio arreglo. Con ella **no existen FK ni unicidad
física sobre cada ID**: al guardar y aprobar, servidor debe bloquear la revisión,
reautorizar, verificar existencia, IDs sin repetición, pertenencia al Servicio,
Periodo y padre seleccionado, además de validar que las evidencias de actividad
pertenezcan a los avances seleccionados. Rechazar referencias inválidas, no
eliminarlas silenciosamente. El orden es el del arreglo; cero, algunas o todas son
opciones válidas. Conservar la selección en devoluciones y permitir modificarla
antes de aprobar. Usar control de concurrencia para impedir que una selección
obsoleta sobrescriba otra. La alternativa con tablas relacionales aportaría FK por
tipo, pero fue descartada para este MVP; no se crearán pivotes en MV-080.

El PDF aprobado privado es el artefacto congelado que preserva la presentación,
incluidos nombres y datos que pueden cambiar; guardar sólo IDs y consultar datos
actuales no reproduce por sí mismo un PDF histórico. No se propone duplicar
archivos de evidencia ni snapshots genéricos por renglón. Si se requiere reconstruir
el PDF byte a byte después de perder el original, debe definirse una estrategia de
retención/versionado aparte; no se presume garantizada por las referencias.

### Pertenencia temporal y selección

- Actividades: consultar `maintenance_activity_progresses.maintenance_period_id`
  igual al Periodo; comprobar que su actividad pertenezca al Servicio y que la
  fecha sea válida. Presentar fecha, cantidad, notas y capturista del avance;
  concepto, ubicación, unidad y responsable proceden de la actividad/snapshots
  existentes. No expandir avances de otros Periodos. La evidencia se resuelve
  mediante `maintenance_activity_progress_id`, no por toda la actividad.
- Hallazgos: consultar sólo los del Servicio. Detectados: Periodo original igual
  al corte. Atendidos: `resolved_at` dentro de sus fechas locales inclusivas,
  usando un intervalo de inicio inclusivo y día siguiente al fin exclusivo.
  Anteriores sin atención registrada al instante de referencia: detección anterior
  y `resolved_at` nulo o posterior a ese instante; considerar también cuándo se
  capturó el registro para no presentar un dato aún inexistente como conocido.
  Un hallazgo puede cumplir varias categorías: mostrar una sola fila con etiquetas,
  sin copiarlo ni cambiar su Periodo. El instante de referencia y tratamiento de
  capturas tardías necesitan aprobación; para filas anteriores a MV-079, nulo no
  demuestra que realmente estuvieran pendientes. No existe FK del Periodo de
  atención, de modo que atribuirlo por fecha depende de límites fiables.
- Evidencias: seleccionar IDs del padre incluido, conservar `disk` por fila y
  acceso privado autorizado. Si se quita un padre, no publicar sus fotos; rechazar
  o limpiar explícitamente referencias editoriales incompatibles antes de aprobar.
  Sin nuevos límites de selección hasta resolver P-03.
- Inventario: abierto muestra sólo cálculo provisional MV-074 con instante de
  referencia; `calculate()` actualmente sólo admite `open`, por lo que revisión
  de un corte `submitted` necesita adaptar esa lectura o acordar cómo conservar
  una vista provisional. Aprobado consume snapshot definitivo único; nunca el
  saldo actual. `initial` abre el primer corte y no se suma a entradas; en los
  siguientes, la apertura es el cierre del snapshot anterior. Incluir todos los
  movimientos válidos, aunque su actividad no se seleccione para el PDF.
