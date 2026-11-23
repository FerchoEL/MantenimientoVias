# MV-038 — Revisión operativa y registro de definiciones

**Estado:** preparado para reunión. Este documento no constituye aprobación de operación ni autoriza cambios funcionales, de datos o de cronograma.

**Fecha de preparación:** 2026-11-23  
**Responsable de la reunión:** pendiente de designación  
**Preparado por:** equipo de desarrollo

## Propósito y fuentes contrastadas

Esta guía permite contrastar el flujo actual con la operación de mantenimiento de vías antes de implementar captura de ejecución, evidencias, inventario y reporte oficial. Se consultaron el código y pruebas del repositorio, los documentos de arquitectura, reglas, decisiones, datos, plan y estado, junto con las fuentes originales:

- Documentación Proyecto Mantenimiento Vías KPGroup v1.1: flujo de captura, entidades, roles, evidencias y reporte.
- Reglas de negocio: RN-001 a RN-026 y RC-002 a RC-031.
- Planificación y Gantt: referencia de secuencia, sin modificar fechas.

Las etiquetas no son equivalentes:

- **Implementado y comprobado:** código y prueba automatizada aislada.
- **Documentado pero no comprobado:** aparece en una fuente, sin evidencia de operación real.
- **Pendiente de validación:** requiere respuesta de operación.
- **Definición confirmada por operación:** solo después de registrar fecha, responsable y fundamento.
- **Propuesta técnica sin aprobación:** no cambia reglas hasta su aceptación expresa.

## Diagnóstico de partida

La administración de Servicios, asignaciones y catálogos globales está implementada y cubierta por pruebas. El programa pertenece actualmente al Servicio por una decisión posterior autorizada; sus partidas son planeación y no actividades ejecutadas. Administrador y Jefe de supervisores gestionan programas de Servicios Planeados o Activos con Cliente activo. El Supervisor con asignación vigente consulta, pero no administra.

El programa admite Borrador, Activo y Completado. La activación registra revisión 1. Una reprogramación significativa en programa Activo exige motivo, incrementa revisión y conserva un evento. Cambios de observaciones u orden se auditan sin revisión ficticia. La cancelación es lógica. Todo ello se probó en SQLite aislada, pero falta demostración autenticada en navegador y captura real autorizada en MariaDB para MV-035/MV-036.

Los PDF actuales son muestras de programa e historial: no son reporte oficial por Periodo ni representan partidas previstas como ejecución. La consulta de croquis existe, pero la validación real con GCS y navegador sigue pendiente. Captura de ejecución, evidencias, hallazgos, inventario y flujo del reporte aprobado aún no están implementados.

## Guion de demostración

Usar datos de demostración aislados o un Servicio real solo con autorización expresa. No crear ni modificar datos operativos durante la revisión.

1. Mostrar alta, consulta y estados del Servicio con Administrador/Jefe; explicar el alcance por asignación vigente del Supervisor.
2. Revisar asignaciones de supervisor y confirmar cómo reflejan los relevos y vigencias reales.
3. Mostrar apertura y cierre base de Periodos; separar cortes parciales y reaperturas, aún pendientes.
4. Recorrer categorías, conceptos, subopciones y unidades; validar código, unidad y obligatoriedad por concepto.
5. Abrir **Programa de trabajo** de un Servicio, agregar una partida y remarcar que no crea ejecución ni inventario.
6. Activar manualmente el programa y confirmar responsable y revisión necesaria.
7. Reprogramar una cantidad o ubicación y revisar motivo, revisión e historial; cambiar solo observaciones u orden para distinguir auditoría administrativa.
8. Cancelar una partida y revisar conservación de responsable, fecha, motivo e histórico.
9. Abrir **Ver historial** y comprobar que muestra diferencias legibles, sin JSON.
10. Descargar programa e historial PDF; precisar que no son el reporte final al cliente.
11. Consultar una Vía y su croquis; validar disponibilidad, vigencia y utilidad con operación.

## Matriz de validación operativa

| ID | Módulo | Funcionalidad y comportamiento actual | Regla documentada | Aspecto / pregunta para operación | Respuesta recibida | Evidencia o referencia | Responsable | Estado | Impacto técnico | MV relacionada |
|---|---|---|---|---|---|---|---|---|---|---|
| OP-01 | Servicios | Alta y consulta implementadas; Supervisor solo ve asignados vigentes. | RC-002, RC-003. | ¿Pedido, nombre, fechas y periodicidad cubren la identificación real? | — | MaintenanceService, Policies, pruebas de autorización. | Pendiente | Pendiente de revisión | Formularios y reglas del Servicio. | MV-022 a MV-027 |
| OP-02 | Asignaciones | Vigencias implementadas; se permiten simultáneas. | RN-001, RC-002/003. | ¿Quién registra relevos y qué consulta histórica se requiere al vencer? | — | MaintenanceServiceSupervisor; RN-001. | Pendiente | Pendiente de revisión | Scope y auditoría de acceso. | MV-025 a MV-027 |
| OP-03 | Periodos | Apertura/cierre base implementados y probados en aislamiento. | RN-002, RN-003, RC-030. | ¿Cómo se cierra una quincena incompleta o un Servicio que termina antes? | — | MaintenancePeriodLifecycle; pendientes MV-030. | Pendiente | Pendiente de revisión | Estados, validaciones y reporte por Periodo. | MV-030 / futuro |
| OP-04 | Catálogos | Categorías, conceptos, subopciones y unidades implementados; Admin/Jefe administran. | RC-005, RC-007. | ¿Qué conceptos requieren subopción, cantidad o ubicación, y cuáles son generales de Planta? | — | MV-031/MV-032; P-01/P-02. | Pendiente | Pendiente de revisión | Validación de programa y ejecución. | MV-031, MV-032, futura captura |
| OP-05 | Programa | Partidas previstas por Servicio; no crea ejecución ni inventario. | RC-005 y decisión posterior por Servicio. | ¿Representa el alcance contratado y quién lo aprueba? | — | MaintenanceWorkProgram; MV-034/MV-035. | Pendiente | Pendiente de revisión | Campos, permisos y flujo de aprobación. | MV-034 a MV-036 |
| OP-06 | Programa | Activación Borrador → Activo con al menos una partida vigente. | RC-031. | ¿Quién activa y qué revisión previa necesita? | — | Método activate de MaintenanceWorkProgram. | Pendiente | Pendiente de revisión | Policy, notificaciones y procedimiento. | MV-036 |
| OP-07 | Programa | Reprogramación significativa activa exige motivo, revisión y fotografía histórica. | RC-031; decisión MV-036. | ¿Qué cambios se bloquean después de iniciar ejecución y quién los autoriza? | — | Método save; eventos inmutables. | Pendiente | Pendiente de revisión | Vínculo entre planeación y ejecución. | MV-036 / futura captura |
| OP-08 | Programa | Cancelación lógica; conserva partida, motivo y evento. | RC-031, RC-034. | ¿Qué ocurre si ya existe ejecución asociada? | — | Método cancel de MaintenanceWorkProgram. | Pendiente | Pendiente de revisión | Reglas de desviación e histórico. | MV-036 / futura captura |
| OP-09 | Historial | Modal legible y PDF independiente, con pruebas automatizadas. | RC-031, RC-034. | ¿La vista permite identificar responsable, cambio y motivo sin datos adicionales? | — | RelationManager y PDF de historial MV-037. | Pendiente | Pendiente de revisión | Ajuste de interfaz, sin cambiar auditoría. | MV-037-B |
| OP-10 | PDF | Muestras de programa e historial disponibles; no son reporte oficial. | RN-020 a RN-023; RC-024 a RC-026. | ¿Qué contenido es interno y cuál se entrega al cliente? | — | MV-037 y formato de referencia. | Pendiente | Pendiente de revisión | Diseño del reporte oficial y selección editorial. | MV-037 / MV-045+ |
| OP-11 | Croquis | Consulta por Vía implementada; validación manual/GCS pendiente. | RC-024. | ¿El croquis es correcto y cuándo debe incluirse en el reporte? | — | MV-018; RC-024. | Pendiente | Pendiente de revisión | GCS, selección y PDF final. | MV-018 / reportes |
| OP-12 | Ejecución y evidencias | Documentadas, no implementadas. | RN-003, RN-006 a RN-008; RC-006, RC-016 a RC-019. | ¿Cómo se capturan varios días, no programadas, desviaciones y evidencias? | — | Fuentes originales; no existe módulo de ejecución. | Pendiente | Pendiente de revisión | Modelo, UI, Periodos, GCS e inventario. | MV-039+ |

— significa que no se recibió respuesta. Ninguna fila pasa a **Confirmado** sin fecha, responsable y fundamento registrados.

## Preguntas prioritarias

### Programa y reprogramación

- ¿El programa requiere fechas previstas, supervisor previsto u otros datos por partida?
- ¿Todas las actividades requieren cantidad? ¿Qué unidad aplica a una actividad general de Planta?
- ¿Qué conceptos requieren subopciones? ¿Cuándo es obligatoria vía, tramo, cambio o ninguna ubicación?
- ¿Quién crea, activa, modifica y cancela una partida? ¿Se necesita aprobación distinta de la trazabilidad actual?

### Ejecución

- ¿Una actividad de varios días se registra como un registro con inicio/fin, avances diarios o ambos?
- ¿Una partida puede ejecutarse en varios Periodos? ¿Cómo se identifica lo pendiente al cerrar?
- ¿Cómo se registra una actividad no programada y quién valida el motivo de desviación?
- ¿Qué sucede si la cantidad ejecutada supera la programada?
- ¿Qué modificación o cancelación se admite después de existir ejecución?

### Evidencias y croquis

- ¿Cuántas fotografías se requieren por actividad y cuáles son obligatorias antes/después?
- ¿Qué metadatos acompañan una evidencia: fecha, ubicación, responsable, descripción u otros?
- ¿Quién selecciona evidencias para el reporte y valida el croquis de las vías involucradas?

### Periodos y reportes

- ¿Cómo manejan cortes parciales, Servicios sin fin definido y terminaciones previas a una quincena completa?
- ¿Quién revisa y autoriza el cierre operativo antes del envío?
- ¿Qué columnas son indispensables para el control interno y cuáles para el PDF del cliente?
- ¿Quién selecciona actividades, hallazgos y evidencias del reporte final?

## Minuta y registro de decisiones

Completar una fila por respuesta efectiva. Si cambia una regla existente, registrar primero el cambio solicitado; no actualizar código, reglas ni decisiones como aprobadas sin autorización posterior.

| Fecha | Pregunta / ID | Decisión o respuesta literal | Fundamento operativo | Responsable | Evidencia adjunta | Estado | Impacto técnico y MV | Seguimiento |
|---|---|---|---|---|---|---|---|---|
| AAAA-MM-DD | OP-XX | Pendiente | Pendiente | Pendiente | Minuta, ejemplo o formato | Pendiente de revisión | Pendiente | Pendiente |

Estados permitidos: **Pendiente de revisión**, **Confirmado**, **Cambio solicitado**, **En análisis** y **No aplica**.

## Lista de ajustes resultantes

| Observación | Clasificación | Regla o evidencia afectada | Decisión requerida | MV prevista | Responsable | Estado |
|---|---|---|---|---|---|---|
| Columna indispensable ausente en una pantalla. | Ajuste de interfaz | Captura o reporte | Validar columna y público. | Por definir | Operación / Desarrollo | Pendiente de revisión |
| Una actividad ejecutada puede exceder lo planeado. | Cambio de regla de negocio | RN-006 / futura captura | Definir bloqueo, aviso o autorización. | Por definir | Operación | Pendiente de revisión |
| Fotos antes/después requeridas. | Información pendiente | RN-008, RC-016 a RC-019 | Definir mínimos y selección. | Futuras evidencias | Operación | Pendiente de revisión |

Clasificaciones permitidas: **Error de implementación**, **Ajuste de interfaz**, **Cambio de regla de negocio**, **Funcionalidad futura** e **Información pendiente**.

## Dependencias con las siguientes actividades

| Definición pendiente | Bloquea o condiciona | Riesgo si se implementa sin definición |
|---|---|---|
| Ubicación, cantidades y subopciones requeridas por concepto. | Captura de actividades y reglas de catálogo. | Contradicciones entre programa y ejecución. |
| Ejecución multi-día, no programada y sobre-ejecución. | Modelo de actividad, vínculo a partidas y Periodos. | Duplicidad o pérdida de trazabilidad. |
| Inmutabilidad después de iniciar ejecución. | Reprogramación y cancelación MV-036. | Alterar planeación histórica o resultados ejecutados. |
| Cortes parciales y cierre operativo. | Periodos avanzados y reportes. | Rangos ambiguos e información incompleta. |
| Cantidad, tipo y selección de evidencias. | GCS, evidencias y PDF final. | Incumplir evidencia obligatoria o saturar reportes. |
| Contenido interno, cliente, folio y selección editorial. | Reporte final aprobado. | Confundir la muestra PDF con documento oficial. |
| Croquis válido e inclusión por reporte. | Consulta de croquis y PDF final. | Entregar una vía o archivo incorrecto. |

## Cierre de la sesión

Adjuntar la minuta, completar respuestas y responsables, y cambiar solo las filas con evidencia a **Confirmado**. Después podrán actualizarse documentos de decisiones y reglas con fecha, responsable, referencia e impacto. No modificar automáticamente fechas del Gantt.

MV-038 no se considera terminado por crear este documento: requiere la reunión con operación y el registro de sus observaciones y definiciones confirmadas.

