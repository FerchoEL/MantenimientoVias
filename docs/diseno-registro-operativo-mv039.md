# MV-039 — Diseño del registro operativo de actividad

**Estado:** propuesta técnica para revisión funcional. No crea migraciones, tablas, formularios, permisos ni registros.

**Fecha:** 2026-11-23  
**Actividades posteriores:** MV-040 a MV-044

## Auditoría del modelo actual

| Componente | Estado comprobado | Límite para ejecución futura |
|---|---|---|
| Servicio | Implementado; pertenece a Planta; estados Planeado, Activo, Terminado, Cancelado. | La captura nueva debe validar Servicio Activo y Cliente activo; no cambiar acceptsNewOperations. |
| Periodo | Implementado; tiene Servicio, rango e hitos; no contiene actividades. | RN-003 exige que cada avance operativo se asocie a un Periodo. |
| Programa y partidas | Implementados por Servicio; contienen previsión, cantidad, ubicación, revisión y cancelación. | No son ejecución ni sus cantidades se pueden usar como ejecutadas. |
| Catálogos | Concepto, subopción y unidad implementados. | La ejecución necesita sus propios valores históricos frente a renombres o desactivación. |
| Infraestructura | Vía pertenece a Planta; Tramo a Vía; Cambio directamente a Planta. | La ubicación debe pertenecer a la Planta del Servicio. |
| Asignaciones | Supervisor-Servicio con vigencia y Policies. | El Supervisor solo opera Servicios asignados vigentes. |
| Actividades y evidencias | No existen tablas, modelos, Policies ni formularios. | MV-040 deberá crear el modelo; MV-041 a MV-044 lo expondrán. |

Fuentes contrastadas: RN-003, RN-004, RN-006, RN-007 y RN-008; RC-006, RC-007, RC-016 a RC-019 y RC-031; decisiones MV-029 a MV-037 y revisión MV-038.

## Distinción funcional

| Entidad | Significado | No representa |
|---|---|---|
| Partida programada | Previsión contratada, cantidad y ubicación esperada. | Trabajo realizado. |
| Actividad ejecutada | Trabajo lógico realmente iniciado por un Supervisor. | Reporte o evidencia. |
| Avance diario | Cantidad ocurrida en una fecha y Periodo concretos. | Cambio del programa. |
| Evidencia | Archivo futuro asociado a una ejecución. | Actividad por sí sola. |
| Reporte | Representación editorial de ejecución por Periodo. | Registro operativo ni programa. |

## Alternativas para ejecución multidiaria

| Criterio | A: cada registro fechado es actividad | B: actividad principal con avances diarios |
|---|---|---|
| 80 M + 100 M + 70 M | Tres actividades independientes. | Una actividad y tres avances. |
| Acumulado | Agrupar filas por enlace y unidad. | Sumar avances de la actividad. |
| Periodos distintos | Cada actividad tiene Periodo; se pierde unidad lógica. | Cada avance tiene Periodo propio. |
| Estado | Debe inferirse entre filas. | Pertenece a la actividad principal. |
| Evidencia/reporte | Repite concepto y ubicación por día. | Puede relacionarse con avance o actividad. |
| Correcciones | Más difícil identificar conjunto afectado. | Auditables por avance y actividad. |
| Complejidad | Menor esquema, mayor complejidad de consultas. | Una tabla adicional, mejor integridad. |

### Recomendación técnica sin aprobación funcional

Se recomienda la alternativa B: una actividad principal y uno o más avances diarios. RN-007 permite trabajos de varios días y esta alternativa permite distintos Periodos sin duplicar la actividad ni mezclar planificación con ejecución. El avance diario es el registro de RN-003; la actividad principal es su contenedor lógico.

Queda pendiente definir quién completa la actividad, cuándo se admiten avances y cómo se corrige después de envío, aprobación o cierre.

## Relaciones propuestas

    MaintenanceService 1 ── N MaintenanceActivity
    MaintenanceWorkProgramItem 0 ── N MaintenanceActivity
    MaintenanceActivity 1 ── N MaintenanceActivityExecution
    MaintenancePeriod 1 ── N MaintenanceActivityExecution
    MaintenanceActivity 1 ── N MaintenanceActivityEvent
    User 1 ── N Activity / Execution / Event

## Estructura SQL propuesta para MV-040

La siguiente estructura es conceptual. No es una migración ni una autorización para crear tablas.

### maintenance_activities

| Campo | Tipo | Nulo | Finalidad |
|---|---|---:|---|
| id | BIGINT UNSIGNED | no | Identidad. |
| maintenance_service_id | BIGINT UNSIGNED, FK restrictiva | no | Servicio propietario. |
| maintenance_work_program_item_id | BIGINT UNSIGNED, FK restrictiva | sí | Partida prevista de origen. |
| maintenance_activity_concept_id | BIGINT UNSIGNED, FK restrictiva | no | Concepto. |
| maintenance_activity_suboption_id | BIGINT UNSIGNED, FK restrictiva | sí | Subopción compatible. |
| maintenance_unit_id | BIGINT UNSIGNED, FK restrictiva | no | Unidad. |
| concept_code, concept_name, suboption_name, unit_name, unit_symbol | VARCHAR históricos | según dato | Lectura estable del catálogo al capturar. |
| track_id, track_section_id, track_switch_id | BIGINT UNSIGNED, FKs restrictivas | sí | Una ubicación operativa. |
| origin | VARCHAR(30) | no | Propuesta: programada, solicitud_cliente, solicitud_supervisor, otra. |
| deviation_reason | TEXT | sí | Motivo de desviación si una regla futura lo requiere. |
| program_revision | UNSIGNED INTEGER | sí | Revisión aplicable al crear la actividad. |
| planned_quantity_reference | DECIMAL(12,2) | sí | Referencia planeada, nunca ejecución. |
| program_snapshot | JSON | sí | Instantánea mínima de programa y partida. |
| status | VARCHAR(20) | no | Propuesta: pendiente, en_proceso, completada, cancelada. |
| started_at, completed_at, cancelled_at | DATETIME | sí | Hitos. |
| cancelled_by | BIGINT UNSIGNED, FK restrictiva | sí | Actor de cancelación. |
| cancellation_reason | TEXT | sí | Motivo. |
| created_by, updated_by | BIGINT UNSIGNED, FKs restrictivas | no | Auditoría de actor. |
| timestamps | TIMESTAMP | no | Auditoría técnica. |

La instantánea no sustituye FKs ni historial del programa. Conserva la referencia visible con la que se creó la ejecución y no se recalcula tras una reprogramación.

### maintenance_activity_executions

Cada fila representa un avance y pertenece al Periodo que contiene su fecha.

| Campo | Tipo | Nulo | Finalidad |
|---|---|---:|---|
| id | BIGINT UNSIGNED | no | Identidad. |
| maintenance_activity_id | BIGINT UNSIGNED, FK restrictiva | no | Actividad principal. |
| maintenance_period_id | BIGINT UNSIGNED, FK restrictiva | no | Periodo operativo. |
| execution_date | DATE | no | Fecha real. |
| quantity | DECIMAL(12,2) | no | Cantidad ejecutada positiva. |
| captured_by | BIGINT UNSIGNED, FK restrictiva | no | Usuario que captura. |
| notes | TEXT | sí | Observación. |
| created_by, updated_by | BIGINT UNSIGNED, FKs restrictivas | no | Auditoría. |
| timestamps | TIMESTAMP | no | Auditoría técnica. |

No se repiten concepto, unidad ni ubicación en cada avance. Un cambio semántico de esos datos requiere otra actividad principal o una regla de corrección aprobada.

### maintenance_activity_events

Se justifica para conservar correcciones, cancelaciones y cambios de estado sin depender solo de updated_at.

| Campo | Tipo | Finalidad |
|---|---|---|
| id | BIGINT UNSIGNED | Identidad. |
| maintenance_activity_id | FK restrictiva | Actividad afectada. |
| maintenance_activity_execution_id | FK restrictiva nullable | Avance afectado. |
| operation | VARCHAR(40) | creación, actualización, corrección, cancelación o cambio_estado. |
| before_values, after_values | JSON nullable | Fotografía mínima de la modificación. |
| reason | TEXT nullable | Motivo cuando aplique. |
| created_by, created_at | FK restrictiva y timestamp | Actor y fecha inmutables. |

### Índices y restricciones

- Índices por Servicio y estado, y por partida de programa en actividades.
- Índices por Periodo y fecha, y por actividad y fecha en avances.
- Índices de FKs no cubiertos por el motor.
- Validar transaccionalmente que el Periodo sea del Servicio y que execution_date esté dentro de su rango.
- Validar que la ubicación sea de la Planta del Servicio. Un Tramo se valida por su Vía; un Cambio por su Planta.
- No imponer unicidad por actividad-fecha: operación no ha definido si puede haber varios avances o turnos el mismo día.

## Relaciones Eloquent propuestas

- Servicio tiene muchas actividades.
- Partida de programa tiene muchas actividades; el enlace es opcional.
- Actividad pertenece a Servicio, Partida opcional, Concepto, Subopción opcional, Unidad, ubicación opcional y actores.
- Actividad tiene muchos avances y eventos.
- Avance pertenece a Actividad, Periodo y capturador.
- Periodo tiene muchos avances.
- Evento pertenece a Actividad, Avance opcional y creador.

## Reglas de validación y autorización propuestas

1. Crear actividad o avance exige acceso al Servicio y asignación vigente del Supervisor. El permiso de captura debe definirse explícitamente; no se hereda de programa ni catálogo.
2. Captura nueva solo en Servicio Activo y Cliente activo, salvo decisión posterior. La excepción del programa Planeado/Activo no se extiende.
3. El avance exige Periodo vigente y no cerrado. Qué estados de Periodo admiten captura requiere definición.
4. Cantidad ejecutada positiva y con límite técnico DECIMAL(12,2). No bloquear contra lo planeado sin decisión sobre sobre-ejecución.
5. Subopción compatible; nuevas referencias activas. Las históricas no se invalidan por desactivación.
6. Una sola ubicación entre vía, tramo o cambio. La obligatoriedad y actividades generales de Planta no están aprobadas.
7. Actividad originada en programa conserva partida, revisión, cantidad de referencia e instantánea. Una no programada deja partida nula, registra origen y motivo conforme a la regla aprobada.
8. Correcciones posteriores crean evento y no mutan la instantánea de programa. No cambian el cierre Approved → Closed de MV-030.

## Escenarios

### A. 250 M en tres días

Una actividad ligada a la partida conserva revisión y referencia de 250 M. Tres avances registran 80 M, 100 M y 70 M. El acumulado es 250 M. Si cada fecha cae en otro Periodo, cada avance usa su propio Periodo sin duplicar la actividad.

### B. No programada

Se crea actividad con partida nula, origen, concepto, unidad, ubicación y snapshot de catálogo. Sus avances se vinculan a Periodos. No se altera automáticamente el programa. La obligatoriedad del motivo está pendiente.

### C. Reprogramación después de 80 M

La actividad capturada en revisión 1 conserva esa revisión, cantidad de referencia y snapshot. Un cambio posterior de 200 M a 250 M solo sirve de referencia a nuevas actividades; no cambia retroactivamente los 80 M.

### D. Sobre-ejecución

El esquema conserva acumulado 230 M y referencia 200 M. Operación debe elegir entre bloquear, permitir con justificación, exigir autorización o solo registrar desviación.

### E. Corrección

La recomendación es evento inmutable y corrección compensatoria tras envío/cierre, sin modificar silenciosamente el avance. La regla de flujo no está aprobada.

### F. Ubicación

Se valida contra la Planta del Servicio. Tramo se resuelve por su Vía y Cambio por su Planta. La matriz concepto-ubicación y el trabajo general de Planta siguen pendientes.

## Decisiones pendientes

| Situación | Alternativas | Recomendación técnica, sin aprobación | Riesgo | MV |
|---|---|---|---|---|
| Multidía | Filas independientes; actividad con avances. | Actividad principal con avances diarios. | Duplicar trabajo o perder relación entre días. | MV-040, MV-044 |
| No programada | Bloquear; permitir con origen; requerir autorización. | Partida nula, origen y motivo configurable. | Cambiar indebidamente la planificación. | MV-040, MV-043 |
| Sobre-ejecución | Bloquear; justificar; autorizar; registrar. | Persistir referencia y acumulado, sin bloqueo inicial. | Crear regla implícita incorrecta. | MV-041, MV-043 |
| Reprogramar tras inicio | Bloquear; solo futuras ejecuciones; autorización. | Congelar snapshot de cada actividad. | Reescribir historia de ejecución. | MV-040, MV-043 |
| Corrección histórica | Editar; compensar; revisión aprobada. | Evento inmutable y compensación tras envío/cierre. | Perder auditoría o violar cierre. | MV-041 |
| Ubicación | Siempre; por concepto; general de Planta. | Opcional en esquema, validada por Planta. | Incumplir RN-004 o impedir trabajo válido. | MV-042 |
| Estados | Cuatro estados; simplificar. | Pendiente/en proceso/completada/cancelada. | Flujo no operable o no reportable. | MV-041, MV-044 |
| Varios Periodos | Prohibir; permitir avances por Periodo. | Avances por Periodo bajo actividad principal. | Corte incompleto o duplicidad. | MV-040, MV-044 |
| Evidencias | Por actividad; por avance; ambas. | Decidir antes de crear FK de evidencia. | Fotos sin contexto temporal. | Evidencias posteriores |

## Preparación para MV-040 a MV-044

1. MV-040 crea las tres entidades solo tras aprobar los campos y transiciones que condicionan el esquema; incorpora factories y pruebas aisladas.
2. MV-041 crea captura de actividad y avances con autorización de Servicio y Periodo.
3. MV-042 aplica la regla de ubicación aprobada reutilizando Planta–Vía–Tramo y Planta–Cambio.
4. MV-043 implementa origen, motivo y tratamiento aprobado de desviación/sobre-ejecución.
5. MV-044 expone avances diarios y acumulados; no anticipa evidencias ni reporte final.

## Conclusión

La alternativa recomendada mantiene separadas planeación y ejecución, soporta varios días y Periodos, y conserva la referencia histórica del programa. MV-039 no está funcionalmente aprobado: faltan decisiones de operación sobre sobre-ejecución, no programadas, correcciones, ubicación, estados y evidencias. No iniciar MV-040 automáticamente.

## Aclaración vigente MV-041-R — 2026-11-27

La captura real se define como diaria y operativa: el Programa guía, pero no limita los conceptos activos que un Supervisor autorizado puede registrar. La implementación actual que exige una partida programada es parcial y deberá sustituirse en una corrección acotada que resuelva el Periodo por fecha y cree el avance correspondiente, sin convertir la planeación en ejecución.

