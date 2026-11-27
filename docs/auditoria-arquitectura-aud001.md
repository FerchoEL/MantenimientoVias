# AUD-001 — Auditoría de arquitectura y cumplimiento operativo

**Fecha:** 2026-11-26  
**Alcance:** lectura de código, migraciones, documentación, pruebas y metadatos de la MariaDB operativa. No se ejecutaron migraciones, seeders, pruebas, escrituras GCS ni cambios de datos.  
**Criterio de evidencia:** requisito original (RN/RC y PDFs), decisión posterior aprobada, propuesta técnica, implementación en repositorio y estado físico se distinguen expresamente.

## Resultado ejecutivo

La arquitectura base es coherente con el MVP y la separación **planificación por Servicio / ejecución por Actividad y avance diario** es la dirección correcta. No hay tablas fantasma confirmadas en el código ni en la MariaDB operativa. Sin embargo, **no procede iniciar MV-041 sin ajustes acotados de diseño de la frontera de captura**: la periodicidad semanal/mensual/`none` sigue siendo manual y no continua; y la persistencia de MV-040 no está aplicada a la base operativa, aunque sí está validada en una MariaDB aislada.

La recomendación es: **continuar MV-041 con ajustes acotados, precedidos por aprobación operativa de los puntos indicados y por un plan autorizado de aplicación de MV-040**. No se recomienda reestructurar tablas existentes ni eliminar campos en esta auditoría.

## Evidencia y límites

- Repositorio en `007bf55` (`feat(activities): implementar modelos y migraciones MV-040`), sin cambios locales al inicio; los únicos cambios de AUD-001 son estos tres diagnósticos autorizados.
- Versiones comprobadas por Laravel Boost: PHP 8.3, Laravel 13.38.0, Filament 5.10.3, Spatie Permission 8.3.2 y MariaDB 10.11.
- La base operativa tiene 22 migraciones aplicadas hasta `2026_11_23_000001_create_maintenance_work_program_lifecycle_tables`; las tres migraciones MV-040 no están aplicadas. Por eso no existen físicamente `maintenance_activities`, `maintenance_activity_progresses` ni `maintenance_activity_events` allí.
- La evidencia histórica documentada de `docs/estado-proyecto.md` confirma que MV-040 se migró, verificó, revirtió y reaplicó en una MariaDB 10.11 aislada; no acredita el despliegue operativo.
- Los conteos leídos son orientativos de `information_schema`: 2 clientes, 2 plantas, 5 vías, 5 tramos, 0 cambios, 3 servicios, 0 periodos, 2 partidas, 1 encabezado de programa y 4 eventos. Una tabla vacía se clasifica por su finalidad, no como obsoleta.

## Evolución: antes y vigente

```text
Original conceptual
Servicio ──> Periodo ──> Programa / Actividad / Movimiento / Reporte

Vigente (planificación aplicada)
Servicio ──1:1──> Encabezado de programa ──1:N──> Partidas + eventos/revisiones
       └──1:N──> Periodos (identidad del corte)

MV-040, implementado en código pero pendiente en la BD operativa
Servicio ──1:N──> Actividad lógica ──1:N──> Avances diarios ──N:1──> Periodo
                                  └──1:N──> Eventos inmutables
```

El cambio de programa por Periodo a programa por Servicio es una **decisión posterior implementada** (MV-034/MV-036), no una eliminación del corte. El programa conserva planificación y revisiones durante toda la vigencia; cada Periodo sigue siendo la clave del inventario, ejecución agregada y reporte futuro. Las partidas no son ejecución ni sustituyen a los avances.

## Arquitectura vigente por responsabilidad

| Componente | Estado | Responsabilidad comprobada | No hace / pendiente |
|---|---|---|---|
| Core físico | Activo | Cliente → Planta → {Vía → Tramo, Cambio}; FKs restrictivas y catálogos desactivables. | No enlaza automáticamente tramos y cambios. |
| Servicio y asignaciones | Activo | Vigencia contractual, estado y alcance temporal del Supervisor. `visibleTo`/Policy impiden acceso a Servicios ajenos. | La asignación no genera cortes ni permiso de captura por sí sola. |
| Periodo | Activo, sin UI | Identidad del corte, fechas, creador y ciclo base; apertura/cierre transaccionales. | Inventario, envío, aprobación, reporte y generación siguiente no están implementados. |
| Programa | Activo | Una cabecera por Servicio, partidas, snapshots de catálogo, revisión y eventos. | No distribuye partidas entre Periodos ni registra ejecución. |
| Actividad/avance MV-040 | Código y migraciones preparados | Actividad lógica histórica; avance fechado por Periodo; evento inmutable Eloquent. | Sin Resource, Policy específica, servicio transaccional ni tablas operativas aplicadas. |
| Croquis | Activo | Vía guarda disco/ruta privada y se sirve autenticadamente mediante `TrackPolicy`. | Cambio de vía aún no tiene carga de croquis. |
| PDF de programa/historial | Activo | Impresión de planificación e historial de planificación. | No es reporte interno ni PDF final oficial por Periodo. |
| Inventario, hallazgos, evidencias y reporte final | Futuro | RN-009…RN-025 y MV-047+ / MV-059+ los definen. | No hay tablas, flujo, folio ni transferencia de saldo implementados. |

## Servicio y Periodos: comprobación frente a la aclaración operativa

| Pregunta | Evidencia actual | Clasificación |
|---|---|---|
| ¿Semanal exige siete días? | No. `MaintenancePeriodLifecycle::validateDates()` solo fuerza duración para `biweekly`; el test cubre un día y duración variable. | Brecha funcional pendiente de decisión. |
| ¿Mensual exige meses? | No; es manual y admite huecos. | Brecha funcional pendiente de decisión. |
| ¿Hay continuidad? | Solo para quincenal: 15 días inclusivos, anclada al inicio y sin huecos. | Implementado para quincenal. |
| ¿Se generan periodos? | No. `open()` requiere fechas explícitas; no hay job ni UI. | Manual, implementado. |
| ¿Puede haber huecos o un día semanal? | Sí en semanal, mensual y `none`; pruebas lo afirman. | Implementado, pero incompatible con la intención aclarada si ésta se aprueba como regla. |
| ¿Último corte parcial? | Todo corte fuera de vigencia se rechaza; quincenal parcial se rechaza. | Pendiente de decisión. |
| ¿Si acaba el Servicio antes? | No se acorta ni genera cierre; se rechaza lo que rebasa vigencia. | Pendiente de decisión. |
| ¿Qué es `none`? | Enum lo etiqueta «Sin reporte», pero permite periodo manual. | Semántica pendiente de aprobación. |
| ¿Qué dispara aprobar/cerrar? | Cerrar solo marca `closed_at` y estado; no genera inventario, reportes ni siguiente corte. | Pendiente (MV-074, MV-080+). |

La decisión MV-030 aprobó expresamente el comportamiento manual actual. La aclaración de AUD-001 expresa otra intención para semanal/mensual; por precedencia debe resolverse por el responsable, no reinterpretarse como cambio automático.

## Integridad, seguridad y concurrencia

### Garantías físicas MariaDB

- FKs `RESTRICT` preservan referencias de Cliente/Planta/infraestructura/Servicio/catálogos/programa. Las tablas MV-040 declaran las mismas FKs restrictivas en las migraciones, pero no están aplicadas operativamente.
- PKs, unicidades de nombres/códigos y los índices de Servicio/estado, asignaciones, orden de partidas y eventos existen. JSON de eventos de programa tiene `json_valid` en MariaDB.
- La base no puede expresar con las FKs simples: partida y actividad del mismo Servicio; avance, actividad y Periodo del mismo Servicio; pertenencia de subopción al concepto; ubicación de la misma Planta; ni «exactamente una» ubicación.

### Garantías de aplicación

- `MaintenancePeriodLifecycle` bloquea Servicio y Periodo, valida solapes y controla cierre duplicado. El guard de `MaintenancePeriod` bloquea actualizaciones posteriores al cierre.
- `MaintenanceWorkProgram` opera bajo transacción y locks; sus partidas validan concepto/subopción/unidad, una sola ubicación y la Planta del Servicio. Cambios formales activos incrementan revisión y registran evento.
- `MaintenanceActivity` solo valida existencia de FKs, captura etiquetas históricas y comprueba que la partida pertenezca al Servicio. `MaintenanceActivityProgress` verifica, mediante Eloquent, que Actividad y Periodo sean del mismo Servicio.
- Las Policies de Servicio aplican rol, permiso y asignación vigente; no existe todavía Policy ni frontera de escritura para Actividad/Avance. Los eventos son inmutables a través de Eloquent, no mediante un trigger SQL.

## Hallazgos que condicionan MV-041

| ID | Severidad | Hallazgo y evidencia | Acción propuesta | Aprobación |
|---|---|---|---|---|
| AUD-001-01 | Alta | La periodicidad semanal/mensual/`none` permite cualquier duración, un día y huecos; la intención aclarada pide cortes consecutivos conforme a frecuencia. | Resolver semántica de semana, mes, `none`, continuidad y último parcial antes de automatizar o validar captura. | Operativa. |
| AUD-001-02 | Alta | MV-040 existe en código y fue validada en MariaDB aislada, pero faltan sus tres migraciones en la BD operativa. | Preparar revisión de respaldo/estado y aplicación autorizada; no ejecutarla como parte de AUD-001. | Operativa/técnica de despliegue. |
| AUD-001-03 | Alta | Actividad/Avance no tienen servicio de captura transaccional, Policy ni Resource; las comprobaciones cruzadas son solo Eloquent y no bloquean Periodo cerrado/estado de captura. | En MV-041 crear una única frontera transaccional que bloquee Servicio, Periodo y Actividad; reautorice actor y aplique estados decididos. | Diseño técnico, tras definiciones operativas. |
| AUD-001-04 | Media | `MaintenanceActivity` no verifica subopción→concepto, una sola ubicación ni pertenencia de Vía/Tramo/Cambio a la Planta del Servicio; la partida sí lo hace. | Reusar/extraer las comprobaciones de planificación en la frontera de captura, sin añadir constraint SQL precipitado. | Técnica; obligatoriedad de ubicación sigue operativa. |
| AUD-001-05 | Media | No hay regla implementada de sobre-ejecución, actividad no programada, corrección post-cierre, inicio/final de actividad ni evidencia para completar. | Aprobar política y estados antes de exponer acciones de captura/cierre. | Operativa. |
| AUD-001-06 | Media | No hay tablas de inventario, snapshots de corte, reporte interno/final, folio ni PDF persistente. | Mantener Periodo como FK de esos módulos; diseñar cierre idempotente con llave única por periodo y locks de saldo. | Operativa y técnica futura. |
| AUD-001-07 | Baja | `captured_by`, `created_by` y `updated_by` coexisten en avances sin que el flujo esté expuesto. | Conservar: capturador es el hecho operativo; creador/actualizador son auditoría de persistencia. Documentar cuándo pueden diferir al diseñar correcciones. | Operativa para semántica; no eliminar ahora. |
| AUD-001-08 | Baja | `started_at`/`completed_at` no tienen transición ni cálculo implementado. | Conservarlos como marcas declaradas, no inferir primera/última ejecución hasta aprobar la regla. | Operativa. |

## Redundancias evaluadas

| Elemento | Veredicto | Fundamento |
|---|---|---|
| Snapshots de nombre/código/unidad en partida y actividad | Justificada | Preservan histórico ante renombre/desactivación de catálogo. |
| `program_snapshot`, `program_revision`, `planned_quantity_reference` | Justificada | La FK a partida es mutable/reprogramable; el snapshot protege la referencia de ejecución. |
| Cabecera de programa y partidas | Justificada | La cabecera representa estado/revisión/eventos; las partidas representan renglones. |
| Eventos de programa y de actividad | Justificada | Auditan agregados distintos: planificación versus ejecución/corrección. |
| `captured_by` y `created_by` | Potencialmente distinta, no redundante confirmada | Distinguen quién ejecutó/capturó del operador que persistió/corrigió. Falta flujo que materialice la diferencia. |
| `started_at`/`completed_at` frente a avances | No eliminar | Pueden ser decisiones administrativas distintas de mínimo/máximo de avances; semántica pendiente. |
| Totales acumulados de ejecución | No existen | Correcto: deben agregarse desde avances, evitando una segunda fuente mutable. |

## Infraestructura, cambios y croquis

La jerarquía física coincide con la decisión vigente: `Plant → Track → TrackSection` y `Plant → TrackSwitch`. `start_switch_id` y `end_switch_id` fueron retirados de `track_sections`; no hay consumidor productivo residual (solo migraciones/pruebas y un texto técnico histórico). No se halló relación automática Tramo–Cambio. El croquis privado de Vía utiliza controlador autenticado, almacenamiento privado y autorización de `TrackPolicy`; la carga de croquis para Cambios es mejora futura y debe usar el mismo patrón.

## Inventario y reportes: estado y diseño necesario

RN-009…RN-017 y RN-020…RN-025 no están implementadas por la mera existencia de `maintenance_periods`. Para cierre seguro se requerirán, como mínimo: saldo por Planta+Material+Condición; movimientos inmutables identificados por Periodo; resumen congelado por corte; transacción con bloqueo de saldo; marca/idempotencia de traspaso al siguiente Periodo del mismo Servicio; y prohibición de doble cierre. El reporte final requerirá relación única con Periodo, folio inmutable, auditoría de correcciones/selección y PDF persistido tras aprobación. Los PDFs actuales sólo imprimen planificación/historial de programa.

## Migraciones y estado físico

| Hito | Evolución comprobada | Riesgo de rollback |
|---|---|---|
| MV-006…MV-018 | Creación de Core, infraestructura y croquis. | Los `down()` de tablas eliminan datos; no se deben usar en operación. |
| 2026-11-02 | Retira `start_switch_id` y `end_switch_id` tras abortar si existen referencias. | El rollback restaura columnas vacías; no recupera valores. |
| MV-021…MV-030 | Servicio, asignaciones y Periodos. | Rollback destructivo de tablas. |
| MV-031/MV-032 | Catálogos; luego código y unidad opcional de concepto. | El rollback de extensión elimina ambas columnas. |
| MV-034/MV-036 | Partidas, luego cabecera, estado, cancelación y eventos; en operación hasta MV-036. | Revertir MV-036 elimina historial y campos de ciclo. |
| MV-040 | Tres tablas aditivas de actividad/progreso/evento, pendientes sólo en operación. | Su rollback elimina ejecuciones/historial si ya existieran. |

No se ejecutó una instalación limpia durante AUD-001, pues implicaría migraciones. La comparación posible por metadatos y `migrations` confirma un desfase de tres migraciones, no una discrepancia de código: la base operativa coincide con las migraciones hasta MV-036.

## Definiciones operativas pendientes de aprobación

1. Duración contractual del Servicio frente a frecuencia de corte; definición de semana y de mes (calendario o aniversario).
2. Continuidad semanal/mensual, cortes automáticos o manuales y significado de `none`.
3. Último corte parcial, final anticipado y cambio de frecuencia/anclaje sobre historia existente.
4. Disparadores y precondiciones de envío, aprobación y cierre; inventario inicial/final y traspaso idempotente.
5. Actividades no programadas, motivo, ubicación obligatoria/general de Planta, ejecución multidiaria y sobre-ejecución.
6. Correcciones históricas, reapertura, `started_at`/`completed_at` y cierre de actividades.
7. Evidencia obligatoria, reporte interno versus oficial, folio y persistencia del PDF aprobado.

## Respuestas al entregable

1. Se sustituyó el programa por Periodo por programa por Servicio con cabecera/revisiones; los PDFs actuales se limitaron a planificación, no reporte de corte.
2. El inventario físico por tabla, propósito y uso está en el diccionario AUD-001.
3. No hay tablas fantasma confirmadas; las vacías son catálogos, Periodos/Asignaciones sin datos o funciones futuras.
4. No hay campo obsoleto confirmado. Los campos históricos y snapshots se justifican.
5. Cambiaron de responsabilidad: programa (de corte a Servicio), partida (planificación, no ejecución) y Periodo (identidad futura de operación/reportes).
6. Son justificadas las instantáneas, revisiones, auditorías separadas y actores de captura/persistencia.
7. Ninguna redundancia debe eliminarse antes de usar captura real y aprobar semántica operativa.
8. Servicio+Periodicidad soporta quincenas continuas; no garantiza los cortes semanales/mensuales pretendidos.
9. Faltan entidades, transacción/bloqueo, snapshots y traspaso idempotente de inventario.
10. Faltan relación única por Periodo, folio, workflow de revisión/aprobación, contenido y PDF persistente.
11. Las ejecuciones se agrupan mediante `maintenance_activity_progresses`: una Actividad lógica con avances diarios vinculados a Periodos.
12. Antes de MV-041: resolver AUD-001-01 a AUD-001-04 y aplicar MV-040 únicamente mediante cambio autorizado.
13. Las siete definiciones listadas arriba requieren aprobación operativa.
14. Core, Servicio/asignaciones, Periodo como identidad, programa por Servicio, snapshots y croquis privado pueden conservarse sin cambio.

