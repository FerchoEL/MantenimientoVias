# AUD-001 — Matriz de deuda técnica y decisiones

**Criterio:** «comprobado» significa evidencia en migración/código/prueba o metadato leído; no equivale a validación operativa. No se aplicaron correcciones durante la auditoría.

| ID | Grupo | Hallazgo comprobado | Evidencia | Impacto / riesgo | Propuesta y prioridad | Aprobación | MV |
|---|---|---|---|---|---|---|---|
| DT-01 | Bloqueante MV-041 | Semanal/mensual/`none` permiten periodos manuales de 1 día, variables y con huecos. | `MaintenancePeriodLifecycle::validateDates`; `MaintenancePeriodLifecycleTest::test_manual_periods_allow_one_day_gaps_and_variable_duration`; decisión MV-030. | El corte no representa necesariamente la frecuencia operacional declarada. | Definir calendario/aniversario, continuidad, parcial y `none`; adaptar sólo tras aprobación. **P0**. | Operativa. | MV-030, MV-041. |
| DT-02 | Bloqueante MV-041 | Las migraciones MV-040 no están en la BD operativa. | Tabla `migrations` termina en MV-036; faltan tres tablas de actividad. | La captura no puede persistirse operativamente. | Revisar respaldo/estado y aplicar las tres migraciones en cambio autorizado. **P0**. | Despliegue. | MV-040. |
| DT-03 | Bloqueante MV-041 | No existe frontera transaccional de captura, Policy de actividad ni interfaz; modelo no verifica estado del Periodo. | `app/Models/MaintenanceActivity*.php`; ausencia de Resource/controlador; tests sólo de persistencia. | Captura concurrente o no autorizada si se expone directamente. | Servicio de aplicación que bloquee Servicio+Periodo+Actividad, reautorice y cree evento. **P0**. | Técnica tras política operativa. | MV-041. |
| DT-04 | Bloqueante MV-041 | Actividad no valida subopción-concepto ni pertenencia de ubicación a Planta, ni exclusividad de ubicación. | Diferencia entre `MaintenanceActivity` y `MaintenanceWorkProgramItem::validateLocation`. | Datos semánticamente inconsistentes aunque todas las FKs existan. | Reusar validación de ubicación/compatibilidad en la frontera de captura; no añadir CHECK sin analizar datos y decisión `either/none`. **P0**. | Técnica + operativa para obligatoriedad. | MV-041/042. |
| DT-05 | MV-041–044 | Estados de actividad, inicio/final, sobre-ejecución, no programada y corrección no tienen flujo. | MV-039; columnas y enums/modelos sin servicio de transición. | Reglas implícitas o historia mutable. | Acordar matriz de transición y método de corrección compensatoria/evento. **P1**. | Operativa. | MV-041–044. |
| DT-06 | Inventario | No existen tablas de materiales/saldos/movimientos/resumen por Periodo. | Esquema operativo y migraciones; RN-009…017. | No hay cierre ni traspaso de inventario. | Diseñar movimiento inmutable + saldo bloqueado + idempotencia por Periodo. **P1**. | Operativa/técnica. | MV-059–078. |
| DT-07 | Reportes | No existe reporte por Periodo, folio, aprobación ni PDF persistente. | Sólo controladores `MaintenanceWorkProgram*Pdf`; RN-020…025. | Los PDFs de programa podrían confundirse con reporte oficial. | Mantener etiquetas actuales; diseñar entidad única por Periodo y archivo aprobado inmutable. **P1**. | Operativa. | MV-080–094. |
| DT-08 | Seguridad | Inmutabilidad de eventos es sólo Eloquent. | Hooks `updating/deleting`; no trigger SQL. | Acceso SQL privilegiado podría alterar historia. | Aceptable para MVP con acceso de BD restringido; considerar trigger/auditoría de infraestructura después del piloto. **P2**. | Técnica. | MV-041+, piloto. |
| DT-09 | Auditoría | `captured_by`, `created_by`, `updated_by` aún no tienen semántica de flujo publicada. | Migración y factory MV-040. | Confusión de operadores en correcciones delegadas. | Mantener los tres; especificar responsabilidades al crear captura/corrección. **P2**. | Operativa. | MV-041. |
| DT-10 | Historial | `started_at` y `completed_at` no son calculados ni controlados por transición. | Migración/modelo MV-040. | Puede confundirse fecha declarada con primera/última ejecución. | Conservarlos y definirlos antes de mostrarlos al usuario. **P2**. | Operativa. | MV-041/044. |
| DT-11 | Infraestructura | Croquis privado existe sólo para Vías. | `TrackSketchController`, `TrackSketchStorage`; no campo de Cambio. | Cambio sin evidencia gráfica futura. | Extender el mismo patrón tras requerimiento autorizado. **P3**. | Operativa/técnica. | Futuro. |
| DT-12 | Documentación | `KPGroup_CONTEXTO_TECNICO_CODEX.md` conserva texto sobre delimitadores de cambio removidos. | Búsqueda de `start_switch_id/end_switch_id`. | Riesgo de volver a diseñar contra el esquema antiguo. | Actualizar sólo con autorización documental posterior. **P3**. | Documental. | Mantenimiento. |

## Clasificación de atención

- **Antes de MV-041:** DT-01, DT-02, DT-03 y DT-04.
- **Durante MV-041 a MV-044:** DT-05, DT-08, DT-09 y DT-10.
- **Inventario/reportes:** DT-06 y DT-07.
- **Antes del piloto/refactorización no urgente:** revisar DT-08 tras definir la política de acceso directo a BD; no eliminar snapshots ni actores de auditoría.
- **Mejora futura:** DT-11 y DT-12.

## Estructuras que no deben eliminarse

`maintenance_work_programs`, `maintenance_work_program_items`, sus eventos y snapshots; `maintenance_periods`; las tres tablas MV-040 cuando se apliquen; actores `captured_by`/`created_by`/`updated_by`; y los campos de referencia histórica. Ninguno es una tabla/campo fantasma confirmado.

