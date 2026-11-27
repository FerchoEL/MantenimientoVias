# AUD-001 — Diccionario de datos y uso físico

**Corte de evidencia:** 2026-11-26. Tipos, nulabilidad y valores por defecto se leyeron de la MariaDB operativa para tablas aplicadas; las tres tablas MV-040 se documentan desde sus migraciones y la validación aislada, pues no existen todavía en esa base. `N` = NOT NULL, `?` = nullable, `—` = sin default. Las columnas `id`, `created_at`, `updated_at` son PK/autoincremento y marcas Laravel, salvo indicación.

## Inventario de tablas

| Tabla | Estado/filas aprox. | Migración origen | Modelo/consumidor | Propósito actual y recomendación |
|---|---:|---|---|---|
| `clients` | Activa / 2 | 2026-10-27 | `Client`, Resource | Cliente Core. Conservar. |
| `plants` | Activa / 2 | 2026-10-27 | `Plant`, Resource | Planta Core. Conservar. |
| `tracks` | Activa / 5 | 2026-10-29 | `Track`, Resource, croquis | Vía de Planta. Conservar. |
| `track_sections` | Activa / 5 | 2026-10-29; ajuste 2026-11-02 | `TrackSection`, RelationManager | Tramo de Vía; sin relación automática con Cambio. Conservar. |
| `track_switches` | Activa / 0 | 2026-10-29 | `TrackSwitch`, Resource | Cambio de Planta, vacío pero activo. Conservar. |
| `maintenance_services` | Activa / 3 | 2026-11-04 | `MaintenanceService`, Resource | Contrato/servicio y periodicidad. Conservar. |
| `maintenance_service_supervisors` | Activa / 0 | 2026-11-06 | modelo, `visibleTo` | Alcance temporal Supervisor–Servicio; vacío no es obsolescencia. Conservar. |
| `maintenance_periods` | Preparada / 0 | 2026-11-11 | modelo, lifecycle | Identificador de corte operativo. Conservar. |
| `maintenance_activity_categories` | Activa / 2 | 2026-11-11 | Resource | Catálogo global. Conservar. |
| `maintenance_activity_concepts` | Activa / 6 | 2026-11-11; extensión 2026-11-12 | Resource | Concepto y unidad predeterminada opcional. Conservar. |
| `maintenance_activity_suboptions` | Activa / 0 | 2026-11-11 | Resource | Subopción del concepto. Conservar. |
| `maintenance_units` | Activa / 4 | 2026-11-11 | Resource | Catálogo de unidades. Conservar. |
| `maintenance_work_program_items` | Activa / 2 | 2026-11-17; ampliada MV-036 | modelo/RelationManager | Partidas de planificación por Servicio. Conservar. |
| `maintenance_work_programs` | Activa / 1 | 2026-11-23 MV-036 | modelo/servicio | Cabecera 1:1, ciclo y revisión de programa. Conservar. |
| `maintenance_work_program_events` | Histórica indispensable / 4 | 2026-11-23 MV-036 | historial/PDF | Auditoría de planificación. Conservar. |
| `maintenance_activities` | Preparada MV-040 / no aplicada | 2026-11-23 | modelo/factory/test | Actividad lógica de ejecución. Aplicar sólo con cambio autorizado. |
| `maintenance_activity_progresses` | Preparada MV-040 / no aplicada | 2026-11-23 | modelo/factory/test | Avance diario por Periodo. Igual. |
| `maintenance_activity_events` | Preparada MV-040 / no aplicada | 2026-11-23 | modelo/test | Auditoría de ejecución. Igual. |
| `users` | Activa / 0 | Laravel base | `User`, Spatie, FKs | Identidad/actores. Conservar. |
| `permissions`, `roles`, pivotes Spatie | Activas / 45, 3, 114, 0, 0 | 2026-10-21 | Spatie/Policies | Autorización. Conservar. |
| `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs`, `sessions`, `password_reset_tokens`, `migrations` | Infraestructura | Laravel base | Framework | No son dominio ni redundancia; administrar por retención/configuración, no por AUD-001. |

No hay `maintenance_reports`, `materials`, `plant_materials`, `inventory_movements`, `maintenance_period_inventories`, hallazgos, evidencias ni tablas de folio: son módulos futuros, no tablas eliminadas.

## Convenciones de uso

- **Fuente de verdad:** `Física` = FK/índice/default de MariaDB; `Aplicación` = modelo/servicio/Policy; `Pendiente` = propuesta MV o decisión no aprobada.
- **Actor:** `sistema` son timestamps/defaults; `actor` es usuario asignado por servicio de aplicación; `UI` es formulario/Resource ya expuesto.
- Las etiquetas de catálogo (`concept_name`, `unit_symbol`, etc.) son snapshots históricos. No sustituir la FK con la etiqueta.

## Core e infraestructura de negocio

### `clients`

| Campo físico | Regla/uso | Fuente, actor y recomendación |
|---|---|---|
| `id bigint unsigned N` | Identidad. | Física; sistema. |
| `name varchar(150) N` | Nombre del cliente. | UI/modelo; gestor autorizado; no duplicado histórico. |
| `short_name varchar(80) ?` | Nombre corto opcional. | Decisión posterior; UI; conservar. |
| `active tinyint N=1` | Desactivación lógica; bloquea nuevas operaciones en puntos implementados. | Aplicación; gestor; no borra histórico. |
| `created_at`, `updated_at timestamp ?` | Auditoría técnica de fila. | Sistema. |

### `plants`

| Campo físico | Regla/uso | Fuente, actor y recomendación |
|---|---|---|
| `id` | Identidad. | Física. |
| `client_id bigint N` | FK restrictiva a Cliente; índice/unique compuesto con `name`. | Física; UI/modelo; no reasignar a Cliente inactivo. |
| `name varchar(150) N` | Nombre de Planta, único por Cliente. | Física (`UNIQUE(client_id,name)`); UI. |
| `short_name varchar(80) ?` | Nombre corto opcional. | Decisión posterior; UI. |
| `active tinyint N=1` | Estado lógico. | Aplicación/UI; conserva historia. |
| `observations text ?` | Observación administrativa. | UI; no snapshot. |
| timestamps | Auditoría técnica. | Sistema. |

### `tracks`, `track_sections`, `track_switches`

| Tabla/campo | Regla/uso y fuente | Recomendación |
|---|---|---|
| `tracks.id`, `plant_id N` | PK/FK restrictiva a Planta; Vía pertenece a Planta. | Conservar. |
| `tracks.name varchar(120) N`, `code varchar(50) ?` | Únicos por Planta; código nullable permite múltiples NULL en MariaDB. | Conservar; el nombre/código los establece UI. |
| `tracks.sketch_disk varchar(40) ?`, `sketch_path varchar(255) ?` | Metadatos privados de croquis, no binario; `TrackSketchController` reautoriza lectura. | Snapshot técnico vigente; no URL pública. |
| `tracks.active N=1`, timestamps | Estado y auditoría. | Conservar. |
| `track_sections.id`, `track_id N` | PK/FK restrictiva; Tramo sólo pertenece a Vía. | Conservar. |
| `track_sections.name N`, `code ?`, `active N=1`, timestamps | Únicos por Vía; identificadores operativos. | Conservar. `start_switch_id/end_switch_id` no existen físicamente. |
| `track_switches.id`, `plant_id N` | PK/FK restrictiva; Cambio hermano de Vía. | Conservar. |
| `track_switches.code varchar(50) N`, `name varchar(120) N` | Código único por Planta y nombre operativo. | Conservar. |
| `track_switches.description text ?`, `active N=1`, timestamps | Descripción/estado/auditoría. | Conservar; croquis futuro no implementado. |

## Servicio, alcance y corte

### `maintenance_services`

| Campo físico | Significado y controles | Uso/recomendación |
|---|---|---|
| `id` | Identidad de Servicio. | Padre de Periodos, programa y futura ejecución. |
| `plant_id bigint N` | FK restrictiva a Planta. | Establecido en UI; valida Cliente/Planta activa al crear. |
| `name varchar(150) N`, `order_number varchar(80) ?` | Denominación y contrato/pedido. | UI; no hay unicidad de orden. |
| `start_date date N`, `end_date date ?` | Vigencia contractual; `end >= start`. | Modelo; límite para apertura de Periodo. |
| `report_frequency varchar(20) N` | `weekly`, `biweekly`, `monthly`, `none`. | Enum/UI; semanal/mensual/none aún manuales. |
| `status varchar(20) N='planned'` | `planned/active/completed/cancelled`. | Transición con lock en modelo; nueva operación requiere `active`. |
| `notes text ?`, timestamps | Observación y auditoría técnica. | UI/sistema. |

### `maintenance_service_supervisors`

| Campo físico | Significado y controles | Uso/recomendación |
|---|---|---|
| `id`; `maintenance_service_id N`; `user_id N` | Asignación temporal; ambas FKs restrictivas. | `currentFor` exige usuario, activa y fechas inclusivas; no hay exclusividad. |
| `start_date N`, `end_date ?` | Vigencia; fin ≥ inicio por modelo. | Actor gestor; base para `visibleTo`. |
| `active N=1`, timestamps | Revocación lógica y auditoría técnica. | Conservar; tabla vacía sigue preparada. |

### `maintenance_periods`

| Campo físico | Significado y controles | Uso/recomendación |
|---|---|---|
| `id`; `maintenance_service_id N` | Identidad de corte y FK restrictiva al Servicio. | Futura FK de ejecución/inventario/reporte; no duplicar Planta/Cliente. |
| `start_date N`, `end_date N` | Intervalo; modelo exige fin ≥ inicio. | Lifecycle evita solapes y vigencia; continuidad sólo quincenal. |
| `status varchar(20) N` | `open/submitted/changes_requested/approved/closed`. | Enum; cierre bloqueado/atómico; envío/aprobación pendientes. |
| `created_by N` | Actor de apertura, FK restrictiva. | Lifecycle lo establece; no es propietario del corte. |
| `submitted_at ?`, `approved_at ?`, `closed_at ?` | Marcas de workflow. | Sólo `closed_at` se establece hoy; las otras son preparadas. |
| timestamps | Auditoría técnica. | Conservar. |

## Catálogos de actividades

| Tabla/campo | Significado, validación y uso | Fuente/recomendación |
|---|---|---|
| `maintenance_activity_categories.id` | Identidad. | Física. |
| `categories.name varchar(100) N` | Nombre global único; se recorta. | Modelo/Resource; conservar. |
| `categories.description ?`, `active N=1`, `sort_order unsigned N=0`, timestamps | Descripción, baja lógica y orden. | UI/modelo; no borrar. |
| `maintenance_activity_concepts.id`, `maintenance_activity_category_id N` | Concepto y FK restrictiva a Categoría. | Relación jerárquica. |
| `concepts.code varchar(30) ?` | Código textual oficial opcional, no único. | Decisión MV-032-A; no normalizar ceros. |
| `concepts.maintenance_unit_id ?` | Unidad predeterminada opcional, FK restrictiva. | Selección nueva requiere unidad activa; no sustituye unidad efectiva de partida/actividad. |
| `concepts.name varchar(160) N`, `description ?`, `active N=1`, `sort_order N=0`, timestamps | Nombre único por Categoría, estado y orden. | Modelo/Resource; conservar. |
| `maintenance_activity_suboptions.id`, `maintenance_activity_concept_id N` | Subopción y FK restrictiva. | Debe pertenecer al concepto en partida; actividad aún debe repetirlo. |
| `suboptions.name N`, `description ?`, `active N=1`, `sort_order N=0`, timestamps | Nombre único por Concepto, estado y orden. | Catálogo histórico. |
| `maintenance_units.id`; `name varchar(100) N`; `symbol varchar(20) N` | Unidad global, ambos únicos. | UI/modelo. |
| `units.description ?`, `active N=1`, `sort_order N=0`, timestamps | Estado/orden/descripción. | No borrar; usar snapshot al planificar/ejecutar. |

## Programa por Servicio

### `maintenance_work_programs`

| Campo físico | Significado y controles | Uso/recomendación |
|---|---|---|
| `id`; `maintenance_service_id N UNIQUE` | Una cabecera por Servicio; FK restrictiva. | Se crea al operar programa; no es programa por Periodo. |
| `status varchar(20) N='draft'` | `draft/active/completed`. | Servicio transaccional controla ciclo. |
| `revision unsigned N=0` | Revisión de cambios formales; activación es 1. | Fuente de snapshot para ejecución futura. |
| `activated_by ?`, `activated_at ?`; `completed_by ?`, `completed_at ?` | Actor/marca de transiciones, FKs restrictivas. | Conservar para auditoría. |
| timestamps | Auditoría técnica. | Sistema. |

### `maintenance_work_program_items`

| Campo/grupo físico | Significado, quién lo establece y controles | Uso/recomendación |
|---|---|---|
| `id`; `maintenance_service_id N` | Partida del Servicio; FK restrictiva. | Servicio `MaintenanceWorkProgram`; no cambiar Servicio/creador una vez existente. |
| `maintenance_activity_concept_id N`, `maintenance_activity_suboption_id ?`, `maintenance_unit_id N` | Selección de catálogo, FKs restrictivas. | Modelo valida compatibilidad y activos en nuevas selecciones. |
| `track_id ?`, `track_section_id ?`, `track_switch_id ?` | Ubicación opcional con FKs restrictivas. | Modelo exige máximo una y pertenencia a Planta; pendiente política de obligatoriedad. |
| `quantity decimal(12,2) N` | Cantidad planeada positiva (máx técnico). | No es acumulado ejecutado. |
| `notes text ?`, `sort_order unsigned N=0` | Nota y orden administrativo. | UI; cambios no formales dejan evento administrativo. |
| `status varchar(20) N='planned'` | `planned/cancelled`. | Cancelación lógica; índice Servicio+estado. |
| `created_by N`, `updated_by N` | Auditoría de edición. | Servicio los asigna. |
| `cancelled_by ?`, `cancelled_at ?`, `cancellation_reason varchar(1000) ?` | Hecho de cancelación. | Motivo requerido si programa activo. |
| `concept_code ?`, `concept_name N`, `suboption_name ?`, `unit_name N`, `unit_symbol N` | Snapshot de catálogo. | Modelo los captura; histórico justificado. |
| timestamps | Auditoría técnica. | Sistema. |

### `maintenance_work_program_events`

| Campo físico | Significado y controles | Uso/recomendación |
|---|---|---|
| `id`; `maintenance_work_program_id N`; `maintenance_work_program_item_id ?` | Evento de cabecera o partida; FKs restrictivas. | Historial/PDF. |
| `operation varchar(40) N`, `revision unsigned ?` | Tipo de operación y revisión formal asociada. | Servicio lo define, no UI. |
| `before_values json ?`, `after_values json ?` | Snapshot antes/después; MariaDB valida JSON. | Auditoría, no fuente editable de planificación actual. |
| `reason varchar(1000) ?` | Motivo de reprogramación/cancelación. | Obligatorio por servicio ante cambio formal activo. |
| `created_by N`, `created_at timestamp N=current` | Autor y momento. | Inmutable mediante Eloquent; conservar. |

## Ejecución MV-040 (migraciones pendientes en operación)

### `maintenance_activities`

| Campo/grupo | Significado, fuente y estado | Recomendación |
|---|---|---|
| `id`; `maintenance_service_id N` | Actividad lógica del Servicio. | Aplicar con MV-040 autorizado; FK restrictiva. |
| `maintenance_work_program_item_id ?` | Partida de origen si es programada. | Modelo verifica mismo Servicio; snapshot evita reescritura histórica. |
| `maintenance_activity_concept_id N`, `maintenance_activity_suboption_id ?`, `maintenance_unit_id N` | Catálogos efectivos. | Falta validar subopción compatible al capturar. |
| `track_id ?`, `track_section_id ?`, `track_switch_id ?` | Ubicación histórica por FK y nombres snapshot. | Falta validar una sola/planta de Servicio. |
| `responsible_id N`; `created_by N`; `updated_by N`; `cancelled_by ?` | Responsable operativo y auditoría de actores. | Roles/semántica de captura pendientes. |
| `origin varchar(30) N='programmed'`; `status varchar(20) N='pending'` | Origen/estado previstos. | Transiciones y valores autorizados pendientes. |
| `concept_code ?`, `concept_name N`, `suboption_name ?`, `unit_name N`, `unit_symbol N` | Snapshot de catálogo. | Justificado, no eliminar. |
| `track_name ?`, `track_section_name ?`, `track_switch_name ?` | Snapshot de ubicación. | Justificado ante cambios de nombre. |
| `program_revision ?`, `planned_quantity_reference decimal(12,2) ?`, `program_snapshot json ?` | Referencia congelada de programa. | Justificado para reprogramaciones posteriores. |
| `deviation_reason ?`, `notes ?` | Motivo/descripción. | Regla de obligatoriedad pendiente. |
| `started_at ?`, `completed_at ?`, `cancelled_at ?`, `cancellation_reason ?` | Marcas de transición/cancelación. | Definir semántica antes de UI. |
| timestamps; índice `(maintenance_service_id,status)` | Auditoría y consulta por estado. | Índice suficiente inicial; evaluar consultas reales. |

### `maintenance_activity_progresses`

| Campo/grupo | Significado, fuente y estado | Recomendación |
|---|---|---|
| `id`; `maintenance_activity_id N`; `maintenance_period_id N` | Avance de una actividad en un corte; FKs restrictivas. | Modelo verifica mismo Servicio sólo en Eloquent; revalidar bajo lock. |
| `execution_date date N` | Día operativo. | No se valida hoy que caiga dentro del Periodo: definir/reglar en MV-041. |
| `quantity decimal(12,2) N` | Cantidad positiva, dos decimales. | Agregar para acumulados; no almacenar total mutable. |
| `captured_by N` | Actor que declara/captura el avance. | Conservar, distinto potencialmente de creador. |
| `created_by N`, `updated_by N`, `notes ?`, timestamps | Auditoría de persistencia/corrección y nota. | Flujo de correcciones pendiente. |
| índices `(activity_id,execution_date)`, `(period_id,execution_date)` | Consultas por actividad/corte. | Base adecuada para reporte por Periodo. |

### `maintenance_activity_events`

| Campo/grupo | Significado, fuente y estado | Recomendación |
|---|---|---|
| `id`; `maintenance_activity_id N`; `maintenance_activity_progress_id ?` | Auditoría de actividad o avance; FKs restrictivas. | Separada correctamente de eventos de planificación. |
| `operation varchar(40) N`; `before_values json ?`; `after_values json ?`; `reason text ?` | Tipo, diffs y razón. | Determinar operaciones/corrección; JSON físico válido en MariaDB aislada. |
| `created_by N`, `created_at N=current` | Actor/momento. | Inmutable por Eloquent, no por trigger SQL. |
| índice `(activity_id,created_at,id)` | Lectura cronológica. | Conservar. |

## Tablas de seguridad y plataforma

| Tabla | Columnas y finalidad | Uso actual |
|---|---|---|
| `users` | `id,name,email,email_verified_at,password,remember_token,created_at,updated_at`. | Identidad; FKs de creador/responsable/asignación. No documentar contraseñas ni valores. |
| `roles`, `permissions` | `id,name,guard_name,timestamps`; únicos por `name,guard_name`. | Spatie; tres roles y permisos leídos. |
| `model_has_roles`, `model_has_permissions`, `role_has_permissions` | Pivotes `role_id/permission_id`, `model_type/model_id`; FKs a roles/permisos. | Scope/Policies, no datos de negocio. |
| `sessions`, `password_reset_tokens` | Sesión y recuperación de acceso. | Infraestructura de autenticación. |
| `cache`, `cache_locks` | `key,value/owner,expiration`. | Cache y locks técnicos; no saldo ni auditoría de negocio. |
| `jobs`, `job_batches`, `failed_jobs` | Payload, reintentos, estado/errores de colas. | Infraestructura; sin jobs de corte hoy. |
| `migrations` | `id,migration,batch`. | Fuente para detectar que MV-040 está pendiente. |

## Reglas de consulta y escritura identificadas

- **UI productiva actual:** Resources de Core, Servicio, catálogos y partidas; controladores de croquis/PDF de programa. No hay consulta/escritura productiva de Actividad, Avance, Inventario ni Reporte por Periodo.
- **Escritura controlada:** `MaintenancePeriodLifecycle` y `MaintenanceWorkProgram` son fronteras con transacción/locks. Crear un modelo Eloquent directo no equivale a operación autorizada.
- **Lectura de reportes actual:** `MaintenanceWorkProgramSamplePdf` y `MaintenanceWorkProgramHistoryPdf` cargan Servicio/Programa/Partidas/Eventos; no consultan Periodos ni ejecución.

