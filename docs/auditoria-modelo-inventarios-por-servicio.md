# AUD-INVENTARIO-01 / FIX-AUD-INVENTARIO-01 — Resolución de riesgos estructurales

Fecha: 2026-12-09. Alcance: análisis y documentación. No autoriza migraciones,
modelos, interfaces, permisos ni escrituras de datos.

## 1. Resumen ejecutivo y estatus

La decisión RN-INV-001 sustituye la propuesta previa de saldo único compartido por
Planta: cada Servicio conserva inventario propio, aunque dos Servicios pertenezcan
a la misma Planta. No se copian cantidades de contratos anteriores; el último
inventario conocido sólo puede mostrarse como referencia para el nuevo levantamiento.

La continuidad ocurre exclusivamente dentro de un Servicio: el inventario final
del Periodo aprobado es el inicial del siguiente Periodo consecutivo. El snapshot
canónico se asocia al Periodo; el Reporte futuro lo presenta, pero no duplica sus
líneas de inventario. Los inventarios de Servicios distintos nunca se transfieren
automáticamente.

La arquitectura recomendada separa cuatro hechos:

1. Levantamiento: observación física y revisable del Supervisor.
2. Saldo operativo: una cantidad vigente por Servicio y Material.
3. Movimiento: causa inmutable que modifica ese saldo en un Periodo.
4. Corte de inventario del Periodo: resultado congelado y reproducible, consumido
   por el Reporte futuro.

Las cuatro soluciones de esta revisión son recomendaciones estructurales, no
autorizaciones de esquema. Las decisiones funcionales RN-INV-001…006 se conservan;
la implementación de MV-063 sigue pendiente.

## 2. Decisión funcional aprobada

RN-INV-001, RN-INV-002, RN-INV-003, RN-INV-004, RN-INV-005 y RN-INV-006 de la
solicitud AUD-INVENTARIO-01 son la referencia para inventario por Servicio.

| Decisión anterior sustituida | Nueva decisión | Motivo | Consecuencia |
| --- | --- | --- | --- |
| El diseño MV-INVENTARIO-01 proponía saldo futuro único por Planta/Material/condición y Servicio como contexto. | Inventario documental y saldo operativo independientes por Servicio/Material. | Un contrato nuevo puede iniciar con cantidades físicas distintas en la misma Planta. | No usar Plant como dueño del saldo ni transferir contratos. |
| El primer conteo se trataba como línea base de Planta. | Cada Servicio tiene su propio levantamiento inicial aprobado. | No asumir permanencia física entre contratos. | El origen del inventario inicial es el levantamiento del Servicio. |
| La continuidad se describía desde un corte de Planta. | Final aprobado del Periodo N es inicial del Periodo N+1, sólo del mismo Servicio. | RN-INV-002. | Reporte y Periodo requieren vínculo inequívoco por Servicio. |

Fecha de sustitución: 2026-12-09. Documentos afectados: diseño MV-INVENTARIO-01,
modelo de datos, reglas de negocio, arquitectura, decisiones técnicas y estado.

## 3. Situación actual comprobada

- MaintenanceService pertenece a Plant; MaintenancePeriod pertenece a
  MaintenanceService. Las asignaciones de Supervisor son temporales e
  independientes del Periodo.
- materials es el catálogo maestro global. code es único y MaterialType separa
  Nuevo (N) y Recobro (R). maintenance_units y material_groups son referencias
  globales.
- plant_materials sólo habilita localmente un Material en una Planta mediante
  is_enabled. No contiene cantidades, saldo, movimientos ni inventario físico.
- No hay modelo, tabla ni flujo funcional de inventory_movements,
  maintenance_reports, saldo de inventario o inventario congelado.
- MaintenancePeriod existe y tiene estados open, submitted, changes_requested,
  approved y closed, pero no existe aún MaintenanceReport. Los campos
  submitted_at y approved_at del Periodo están preservados por la fuente y las
  pruebas, aunque no hay flujo de reporte que los escriba actualmente.
- Los permisos maintenance.inventory.view, maintenance.inventory.move,
  maintenance.inventory.adjust y maintenance.report.* ya están sembrados; no hay
  Policy o interfaz de inventario/reporte que los consuma.

La documentación fuente v1.1 y Reglas de Negocio establecen: RN-003 asocia cada
movimiento a un Periodo vigente; RN-013 separa existencias por Planta, Material y
condición; RN-014 encadena cierre e inicial del Periodo siguiente del mismo
Servicio/Planta; RN-015 exige trazabilidad. La decisión RN-INV-001 especializa
esa regla para el inventario documental del MVP: su propietario es el Servicio.
No se modifica la fuente; se registra la conciliación de alcance aquí.

## 4. Contradicciones y aclaraciones

| Tema | Hallazgo | Resolución documental |
| --- | --- | --- |
| Planta como dueño del saldo | Arquitectura y reglas derivadas aún resumen saldo por Planta/Material/condición. | RN-INV-001 prevalece para el nuevo modelo: Servicio/Material, con Planta derivable mediante Servicio. |
| Periodo y reporte | El Periodo contiene estados e hitos de revisión; el modelo de Reporte aún no existe. | El Periodo será la fuente única del ciclo de envío/aprobación/cierre. El Reporte 1:1 será el artefacto documental del corte, sin segundo ciclo de aprobación. |
| Catalogación local | plant_materials puede sugerir existencia. | Es sólo habilitación. Un material habilitado puede tener saldo cero; un levantamiento no habilita hasta aprobación. |
| Servicios simultáneos | Un saldo de Planta compartiría cantidades entre contratos. | Se evita con saldo por Servicio/Material; la coexistencia física requiere política operativa pendiente. |

## 4.1 Resolución de los cuatro riesgos de FIX-AUD-INVENTARIO-01

| Riesgo | Situación original | Solución propuesta | Impacto en tablas | Actividad MV | Pendiente de aprobación |
| --- | --- | --- | --- | --- | --- |
| Dependencia MV-073/MV-080 | Líneas de snapshot asignadas a MV-073/074 antes de crear `maintenance_reports` en MV-080. | Usar un único snapshot canónico por Periodo, independiente del Reporte. MV-073 lo diseña; MV-074 lo materializa/encadena; MV-080 crea el Reporte 1:1 que lo consulta; MV-092 lo presenta. | Proponer `maintenance_period_inventories` (cabecera 1:1 al Periodo, incluso si no hay materiales) y `maintenance_period_inventory_lines`; descartar `maintenance_report_inventory_lines`. | 073 diseño; 074 saldo/corte; 080 Reporte; 092 presentación. Se conserva el orden Gantt. | Sí: aprobar nombre, granularidad y campos en revisión de esquema antes de migrar. |
| Doble contabilización inicial | El levantamiento, movimiento initial, saldo y columna initial podían parecer cuatro cantidades sumables. | Una sola materialización transaccional por línea aprobada; `initial` fija saldo base y columna inicial del corte, nunca suma a `entries`. | `inventory_movements.source_lifting_line_id` único; una fila de balance Servicio/Material; línea del corte conserva initial y final. Cantidad cero también deja evento initial de cantidad cero. | 064 crea el movimiento; 067 asegura bloqueo/idempotencia; 073/074 lo refleja. | Sí: aprobar que sólo se materialice con primer Periodo abierto, su relación con habilitación local y la excepción de cantidad cero para tipo initial. |
| Doble ciclo Periodo/Reporte | Ambos diseños repetían estado, envío, aprobación, actores y timestamps; `close()` exige Periodo aprobado. | Reutilizar el ciclo existente del Periodo como fuente única de verdad. Reporte guarda folio/documento y FK única, no estado ni timestamps duplicados. Cerrar sigue exigiendo `approved`; aprobación es la del corte que el Reporte documenta. | Reusar `maintenance_periods.status`, `submitted_at`, `approved_at`, `closed_at`; proponer una bitácora única de transición en MV-087, no replicarla en `maintenance_reports`. | 073/074 se integran con aprobación/cierre del Periodo; 080 produce artefacto; 081+ ejecuta el flujo del Periodo y documento; 087 conserva transiciones. | Sí: Dirección debe confirmar que el Reporte no tenga aprobación editorial independiente y aprobar la bitácora de auditoría. |
| Historial de líneas de levantamiento | `revision` en eventos no identificaba las cantidades exactas que revisó el Jefe. | Versionar líneas: cada envío congela una revisión; devolución abre la siguiente copiando la anterior; aprobación referencia la revisión exacta del evento. | `inventory_lifting_lines` con `revision` y UNIQUE(levantamiento, revisión, material); eventos identifican esa revisión. Sin tabla paralela de snapshots. | Nueva actividad propuesta de captura/revisión, antes de 064. | Sí: aprobar versionado, regla de un borrador por Servicio y conflicto optimista ante ediciones simultáneas. |

### Matriz de fuente de verdad Periodo/Reporte

La recomendación es un solo flujo de aprobación en `MaintenancePeriod`; el Reporte
es un documento 1:1 de ese corte, no un segundo agregado aprobable. Así,
`MaintenancePeriodLifecycle::close()` conserva su contrato: sólo cierra un Periodo
con estado `approved` y sin cierre previo. La aprobación habilita congelar el
inventario del corte; cerrar no vuelve a aprobar ni recalcula el snapshot.

| Estado del Periodo | Estado derivado del Reporte | Actor y operación | Fuente de verdad | Campos actuales reutilizados / adicionales imprescindibles | Redundante que no se propone |
| --- | --- | --- | --- | --- | --- |
| `open` | En preparación, si existe Reporte | Supervisor captura; envío futuro por MV-081. | `maintenance_periods.status` para estado actual; evento para auditoría. | `submitted_at` se conserva como hito compatible; actor se registra en `maintenance_period_events`. | `maintenance_reports.status=draft` y timestamp propio. |
| `submitted` | En revisión | Jefe revisa o devuelve. | Periodo para estado actual; evento inmutable para quién/cuándo. | `submitted_at` y evento con `actor_id`, `created_at`, transición y comentario. | Estado y campos de envío duplicados en Reporte. |
| `changes_requested` | Devuelto | Jefe solicita cambios; Supervisor corrige y reenvía. | Periodo para estado actual; evento para devolución. | Evento con `actor_id`, fecha, transición y comentario obligatorio. | Estado `returned` separado y timestamp gemelo en Reporte. |
| `approved` | Aprobado; snapshot congelado | Jefe aprueba; snapshot se materializa en la misma transacción. | Periodo para estado actual; evento para autoría; snapshot para cantidades congeladas. | `approved_at` y evento de transición con actor/fecha. | Estado y timestamps de aprobación en Reporte. |
| `closed` | Aprobado y cerrado, sin cambiar el documento | Actor autorizado usa `MaintenancePeriodLifecycle::close()` después de `approved`. | Periodo para estado actual; evento para autoría de cierre. | `closed_at` y evento de cierre. | Estado y fecha de cierre de Reporte. |

La fuente oficial describe estados para Periodo y Reporte, pero la aplicación ya
tiene estados y `close()` acoplado a la aprobación del Periodo. Reutilizar el ciclo
evita dos aprobaciones que podrían divergir y conserva el corte operativo como
dueño. Requiere confirmación funcional antes de implementar. Si se exige aprobación
editorial independiente del Reporte, esta propuesta deja de ser válida: se deberá
definir expresamente cómo un Periodo aprobado permanece abierto hasta que se
apruebe el Reporte y autorizar el cambio del contrato de cierre. No introducir
una segunda máquina de estados por inercia.

La futura migración conserva todas las columnas actuales y añade una bitácora
única `maintenance_period_events` (MV-087, alineada con la bitácora del Gantt):
`id`, `maintenance_period_id`, `from_status`, `to_status`, `actor_id`, `comment` y
`created_at`. El comentario es obligatorio al devolver. Esta tabla es la fuente
de auditoría de quién hizo cada transición; `maintenance_periods.status` conserva
el estado actual y sus timestamps existentes como resumen compatible requerido
por el modelo/lifecycle, no como historial de reenvíos. No se duplican eventos,
actores ni comentarios en Reporte.

## 5. Fuente de verdad por responsabilidad

| Concepto | Fuente de verdad propuesta | Persistencia | No es |
| --- | --- | --- | --- |
| Catálogo maestro | materials | Global, histórico. | Existencia ni saldo. |
| Habilitación local | plant_materials | Planta/Material. | Inventario físico. |
| Levantamiento físico | inventory_liftings y sus líneas aprobadas. | Inmutable tras aprobación. | Movimiento ni saldo oficial. |
| Inventario inicial del Servicio | Líneas de la revisión aprobada del primer levantamiento del Servicio. | Materializado una vez en balance y movimiento initial al estar disponible el primer Periodo; queda en snapshot del Periodo. | Copia de otro Servicio. |
| Saldo operativo | service_material_balances. | Una fila por Servicio/Material. | Snapshot de reporte. |
| Movimiento | inventory_movements. | Inmutable y vinculado a saldo/Periodo. | Levantamiento. |
| Corte de inventario | maintenance_period_inventories + sus líneas. | Snapshot único e inmutable al aprobar el Periodo. | Saldo vivo o copia en el Reporte. |
| Reporte | maintenance_reports. | Uno por Periodo; consume el snapshot del Periodo. | Fuente de aprobación o segunda copia de cantidades. |

## 6. Modelo conceptual recomendado

~~~mermaid
erDiagram
  MAINTENANCE_SERVICES ||--o{ INVENTORY_LIFTINGS : posee
  INVENTORY_LIFTINGS ||--o{ INVENTORY_LIFTING_LINES : contiene
  INVENTORY_LIFTINGS ||--o{ INVENTORY_LIFTING_EVENTS : audita
  MATERIALS ||--o{ INVENTORY_LIFTING_LINES : identifica

  MAINTENANCE_SERVICES ||--o{ SERVICE_MATERIAL_BALANCES : posee
  MATERIALS ||--o{ SERVICE_MATERIAL_BALANCES : separa
  SERVICE_MATERIAL_BALANCES ||--o{ INVENTORY_MOVEMENTS : registra
  MAINTENANCE_PERIODS ||--o{ INVENTORY_MOVEMENTS : contextualiza

  MAINTENANCE_PERIODS ||--o| MAINTENANCE_PERIOD_INVENTORIES : congela
  MAINTENANCE_PERIOD_INVENTORIES ||--o{ MAINTENANCE_PERIOD_INVENTORY_LINES : contiene
  MATERIALS ||--o{ MAINTENANCE_PERIOD_INVENTORY_LINES : identifica
  MAINTENANCE_PERIODS ||--o| MAINTENANCE_REPORTS : documenta
~~~

Plant y Client se obtienen mediante Servicio; no se repiten en las nuevas tablas.
Servicio se obtiene de Periodo para movimientos y snapshots; por tanto no se guarda
otra FK de Servicio en esas tablas. Reporte y snapshot son relaciones 1:1 con el
Periodo sin duplicar las líneas del mismo corte.

## 7. Tablas propuestas y diccionario de campos

Las siguientes tablas son diseño para las MVs indicadas, no esquema autorizado.

### inventory_liftings — MV propuesta de levantamiento y revisión

| Campo | SQL | Nulo | Default | Origen/responsable | Escritura/lectura | Regla e histórico |
| --- | --- | --- | --- | --- | --- | --- |
| id | BIGINT UNSIGNED PK | No | auto | Sistema | Todas las relaciones | Clave técnica. |
| maintenance_service_id | FK | No | — | Contexto autorizado | Crear levantamiento; panel Supervisor/Jefe | Dueño del levantamiento; RESTRICT. |
| created_by | FK users | No | — | Usuario autenticado | Crear; historial | Supervisor capturista; RESTRICT. |
| status | VARCHAR(20) | No | draft | Sistema | Flujo | draft/submitted/changes_requested/approved. |
| counted_at | DATE | No | — | Supervisor | Captura y revisión | Fecha física; dentro de vigencia del Servicio. |
| revision | UNSIGNED INT | No | 1 | Sistema | Reenvío/auditoría | Revisión editable actual; el evento enviado/aprobado identifica versión exacta. |
| observations | TEXT | Sí | NULL | Supervisor | Formulario/revisión | Observación general; no duplicable. |
| timestamps | TIMESTAMP | No | — | Sistema | Auditoría | Metadatos estándar. |

No se propone maintenance_period_id aquí: el levantamiento inicial pertenece al
Servicio y puede ocurrir antes de materializar el primer corte. El movimiento
inicial posterior sí exige Periodo por RN-003.

### inventory_lifting_lines — misma MV propuesta

| Campo | SQL | Nulo | Default | Origen/responsable | Escritura/lectura | Regla e histórico |
| --- | --- | --- | --- | --- | --- | --- |
| id | BIGINT UNSIGNED PK | No | auto | Sistema | Relaciones | Clave técnica. |
| inventory_lifting_id | FK | No | — | Sistema | Formulario/revisión | Dueño; RESTRICT. |
| revision | UNSIGNED INT | No | — | Sistema | Formulario/revisión | Parte de la identidad de la versión congelada. |
| material_id | FK | No | — | Supervisor, catálogo global | Formulario/revisión | Único por levantamiento, revisión y material. |
| quantity | DECIMAL pendiente | No | — | Supervisor | Conteo/revisión | Cero permitido; negativo prohibido. Precisión pendiente. |
| observations | TEXT | Sí | NULL | Supervisor | Formulario/revisión | Motivo sujeto a decisión. |
| material snapshots | VARCHAR según catálogo | No | — | Sistema al enviar cada revisión | Revisión/reporte histórico | Sólo code, name, type, unit_name, unit_symbol, group_name. |
| timestamps | TIMESTAMP | No | — | Sistema | Auditoría | Estándar. |

La instantánea se justifica porque el catálogo puede renombrarse o desactivarse.
Las líneas de una revisión enviada son inmutables y conservan lo que revisó el
Jefe; las correcciones crean otra revisión de líneas, no una copia de snapshot
paralela por evento.

### inventory_lifting_events — misma MV propuesta

| Campo | SQL | Nulo | Default | Origen/responsable | Escritura/lectura | Regla e histórico |
| --- | --- | --- | --- | --- | --- | --- |
| id | BIGINT UNSIGNED PK | No | auto | Sistema | Bitácora | Clave técnica. |
| inventory_lifting_id | FK | No | — | Sistema | Bitácora | RESTRICT. |
| revision | UNSIGNED INT | No | — | Sistema | Bitácora | Identifica exactamente las líneas enviadas, devueltas o aprobadas. |
| event | VARCHAR(30) | No | — | Sistema | Bitácora | submitted/changes_requested/approved. |
| actor_id | FK users | No | — | Autenticación | Bitácora | Responsable de transición. |
| comment | TEXT | Sí | NULL | Jefe/Supervisor | Bitácora | Obligatorio en devolución. |
| created_at | TIMESTAMP | No | now | Sistema | Bitácora | Sólo inserción. |

`status` y `revision` en la cabecera representan sólo el estado y la revisión
actuales. `inventory_lifting_events` es la fuente única de actores y tiempos de
cada envío, devolución y aprobación; no se duplican esos hitos en el encabezado.

### service_material_balances — MV-063/MV-067

| Campo | SQL | Nulo | Default | Origen/responsable | Escritura/lectura | Regla e histórico |
| --- | --- | --- | --- | --- | --- | --- |
| id | BIGINT UNSIGNED PK | No | auto | Sistema | Movimientos/consulta | Clave técnica. |
| maintenance_service_id | FK | No | — | Del levantamiento/movimiento | Saldo actual | Propietario; RESTRICT. |
| material_id | FK | No | — | Del levantamiento/movimiento | Saldo actual | Material N/R independiente. |
| quantity | DECIMAL pendiente | No | 0 | Movimiento transaccional | Validar/saldo actual | Una única fila por Servicio/Material; no negativa salvo decisión futura. |
| timestamps | TIMESTAMP | No | — | Sistema | Auditoría técnica | Estándar. |

Unique(maintenance_service_id, material_id) es el bloqueo lógico de una única
existencia operativa. Es una materialización justificada: MV-067/MV-068 requieren
bloqueo y validación eficiente de no negativos. No tiene Plant, unidad, tipo,
grupo, ni cantidades de reporte, porque son derivables o snapshots separados.

### inventory_movements — MV-063 a MV-072

| Campo | SQL | Nulo | Default | Origen/responsable | Escritura/lectura | Regla e histórico |
| --- | --- | --- | --- | --- | --- | --- |
| id | BIGINT UNSIGNED PK | No | auto | Sistema | Kardex/reporte | Clave técnica. |
| service_material_balance_id | FK | No | — | Sistema | Movimiento | Deriva Servicio y Material; RESTRICT. |
| maintenance_period_id | FK | No | — | Contexto autorizado | Movimiento/reporte | Periodo vigente del mismo Servicio. |
| source_lifting_line_id | FK | Sí | NULL | Sistema | Entrada inicial | Único cuando origine la línea inicial aprobada. |
| maintenance_activity_id | FK | Sí | NULL | Operación | Trazabilidad | Sólo cuando la causa sea actividad. |
| type | VARCHAR(30) | No | — | Servicio de dominio | Reporte | initial, entry, exit, adjustment, recovery; catálogo final pendiente. |
| quantity | DECIMAL pendiente | No | — | Operación | Kardex/reporte | Positiva; cero sólo para `initial` que documenta conteo cero. type define efecto. |
| balance_before | DECIMAL pendiente | No | — | Sistema con lock | Auditoría | Snapshot de control, no fuente viva. |
| balance_after | DECIMAL pendiente | No | — | Sistema con lock | Auditoría | Resultado de la transacción. |
| occurred_at | DATETIME | No | — | Sistema/actor | Kardex/reporte | Fecha real de operación. |
| performed_by | FK users | No | — | Autenticación | Auditoría | Actor del movimiento. |
| reason | TEXT | Sí | NULL | Actor | Ajustes/revisión | Obligatorio donde la regla lo exija. |
| timestamps | TIMESTAMP | No | — | Sistema | Auditoría | Sin borrado físico. |

El movimiento inicial se crea sólo tras aprobación del levantamiento, dentro del
primer Periodo abierto del Servicio y antes de cualquier otro movimiento. Una
operación de dominio transaccional procesa todas las líneas de la revisión aprobada:
crea/bloquea cada balance, registra el movimiento `initial` ligado de forma única
a `source_lifting_line_id` y deja el saldo igual a la cantidad aprobada. La
restricción UNIQUE sobre esa FK y el lock de Servicio/levantamiento/línea hacen
idempotente la repetición concurrente. Si la transacción falla, balance y
movimientos revierten juntos; el reintento recupera el conjunto completo. Si el
primer Periodo ya contiene movimientos ordinarios, se rechaza la inicialización
y se exige una conciliación auditada, nunca una inserción retroactiva silenciosa.
La cantidad inicial cero conserva una fila `initial` de cantidad cero como hecho
de origen; es una excepción expresa al requisito positivo general de movimientos.
El movimiento inicial fija el balance, pero no se agrega a `entries`.

Ejemplo: levantamiento N=12 crea balance 12 y movimiento initial 0→12. Una entrada
ordinaria de 3 produce balance 15; el corte muestra Inicial 12, Entradas 3, Final
15. Para cantidad aprobada 0 se conserva initial 0 y saldo 0; una entrada 3
posterior produce Inicial 0, Entradas 3, Final 3.

### maintenance_period_inventories / maintenance_period_inventory_lines — MV-073/MV-074/MV-092

La cabecera identifica que el corte quedó materializado aunque no tenga
materiales; las líneas guardan una fila por Periodo/Material. Es el único snapshot
de inventario del corte. Se crea transaccionalmente al aprobar el Periodo y no se
recalcula después; el Reporte futuro lo consume.

| Campo | SQL | Nulo | Default | Origen/responsable | Escritura/lectura | Regla e histórico |
| --- | --- | --- | --- | --- | --- | --- |
| maintenance_period_inventories.id | BIGINT UNSIGNED PK | No | auto | Sistema | Relación/reporte | Identidad de materialización. |
| maintenance_period_inventories.maintenance_period_id | FK UNIQUE | No | — | Periodo | Aprobar corte/consulta | Un snapshot por Periodo; RESTRICT. |
| maintenance_period_inventories.created_at | DATETIME | No | now | Sistema | Auditoría | Se crea con la aprobación. |
| line.id | BIGINT UNSIGNED PK | No | auto | Sistema | Relación/reporte | Identidad de línea. |
| line.maintenance_period_inventory_id | FK | No | — | Sistema | Reporte | Cabecera del corte; RESTRICT. |
| line.material_id | FK | No | — | Saldo/movimientos | Reporte | Único por corte/material. |
| line material snapshots | VARCHAR según catálogo | No | — | Sistema | Reporte/PDF | Code/name/type/unit congelados. |
| line.initial_quantity | DECIMAL pendiente | No | 0 | Inicial de Servicio o corte aprobado anterior | Reporte/continuidad | No incluye movimiento initial como entrada. |
| line.entries_quantity | DECIMAL pendiente | No | 0 | Movimientos ordinarios de entrada | Reporte | Excluye `initial`. |
| line.exits_quantity | DECIMAL pendiente | No | 0 | Movimientos de salida | Reporte | No negativa. |
| line.adjustments_quantity | DECIMAL pendiente | No | 0 | Movimientos de ajuste | Reporte | Neto con signo, precisión por decidir. |
| line.final_quantity | DECIMAL pendiente | No | 0 | Servicio de dominio | Reporte/continuidad | initial + entries - exits + adjustments. |
| line.timestamps | TIMESTAMP | No | — | Sistema | Auditoría | Inmutable tras aprobación. |

### maintenance_reports — MV-080/MV-081

| Campo | SQL | Nulo | Default | Origen/responsable | Escritura/lectura | Regla e histórico |
| --- | --- | --- | --- | --- | --- | --- |
| id | BIGINT UNSIGNED PK | No | auto | Sistema | Reporte/PDF | Clave técnica. |
| maintenance_period_id | FK UNIQUE | No | — | Periodo | Todas las pantallas | Un reporte por Periodo; RESTRICT. |
| folio | VARCHAR(40) UNIQUE | Sí | NULL | Sistema | Portada/historial | Se asigna según el flujo de envío; formato pendiente. |
| pdf_disk/pdf_path | VARCHAR | Sí | NULL | Sistema | Archivo | Ruta privada del PDF aprobado. |
| timestamps | TIMESTAMP | No | — | Sistema | Auditoría | Artefacto, no ciclo de aprobación. |

No se agregan `status`, `submitted_at` ni `approved_at` al Reporte: se reutilizan
los hitos existentes del Periodo como fuente única de verdad. El Reporte obtiene
su snapshot desde la relación del Periodo, evitando otra FK equivalente. Antes de
implementar debe aprobarse persistir los actores del envío/aprobación en el
Periodo, o confirmar una bitácora durable equivalente; los timestamps sin actor
no bastan para reconstruir quién hizo la transición.

### maintenance_period_events — propuesta asociada a MV-087

| Campo | SQL | Nulo | Default | Origen/responsable | Escritura/lectura | Regla e histórico |
| --- | --- | --- | --- | --- | --- | --- |
| id | BIGINT UNSIGNED PK | No | auto | Sistema | Bitácora | Clave técnica. |
| maintenance_period_id | FK | No | — | Contexto | Revisiones | Periodo dueño; RESTRICT. |
| from_status/to_status | VARCHAR | `from` nullable inicial | — | Servicio de dominio | Historial | Cada transición efectuada del workflow. |
| actor_id | FK users | No | — | Usuario autenticado | Auditoría | Actor de transición; RESTRICT. |
| comment | TEXT | Sí salvo devolución | NULL | Jefe/actor | Revisión | Obligatorio para `changes_requested`. |
| created_at | DATETIME | No | now | Sistema | Auditoría | No actualización ni borrado. |

MV-087 agrega la bitácora de reenvíos/transiciones en un solo lugar. La propuesta
la vincula al Periodo como fuente del workflow; el Reporte la consulta mediante su
Periodo y no mantiene una bitácora duplicada.

## 8. Relaciones, índices y restricciones

- inventory_liftings: índice por maintenance_service_id, status, counted_at;
  máximo un levantamiento inicial activo por Servicio requiere decisión antes de
  crear un UNIQUE parcial no portable.
- inventory_lifting_lines: UNIQUE(inventory_lifting_id, revision, material_id).
- service_material_balances: UNIQUE(maintenance_service_id, material_id).
- inventory_movements: índice por service_material_balance_id, occurred_at, id y
  por maintenance_period_id, occurred_at, id; UNIQUE(source_lifting_line_id)
  para una sola materialización inicial por línea; no borrado físico.
- maintenance_period_inventories: UNIQUE(maintenance_period_id), incluida una
  cabecera sin líneas cuando el corte no tenga materiales.
- maintenance_period_inventory_lines: UNIQUE(maintenance_period_inventory_id, material_id).
- maintenance_reports: UNIQUE(maintenance_period_id) y UNIQUE(folio).
- Todas las FKs RESTRICT para conservar historial. Los índices definitivos deben
  comprobarse con consultas reales de MariaDB al implementar.

## 9. Flujo del Supervisor, revisión y aprobación

1. El Supervisor entra por un Servicio visible con asignación vigente; no por
   Plant ni administración global.
2. Crea/edita su levantamiento inicial en draft con materiales globales activos,
   incluyendo N/R por separado y cantidad cero permitida.
3. Al enviar, se bloquea el borrador, se congela su revisión y snapshot de catálogo
   en esas líneas, y se agrega evento submitted con número de revisión.
4. Jefe autorizado revisa exactamente esa revisión y aprueba o devuelve con motivo.
5. Al devolver, el sistema abre la siguiente revisión editable copiando la anterior;
   las líneas enviadas no se editan. El reenvío congela la nueva revisión.
6. La aprobación referencia la revisión exacta en el evento, revalida servicio,
   planta, cliente, catálogo y actor; cualquier habilitación autorizada y la
   aprobación son atómicas.
7. Un levantamiento aprobado queda inmutable. Corrección posterior es una nueva
   operación auditada, no edición de la evidencia.

La Policy futura debe comprobar permiso, Servicio visible, asignación aplicable,
estado del Servicio y Cliente/Planta. Supervisor no recibe gestión global de
materials ni plant_materials. Se recomienda como máximo un borrador inicial por
Servicio; el lock del Servicio serializa su creación. Las escrituras de líneas
incluyen la revisión que vio el formulario; un lock más comparación de revisión
rechaza con conflicto comprensible la edición concurrente obsoleta. No se hace
merge silencioso de dos Supervisores.

## 10. Inventario inicial, movimientos y continuidad

El primer Periodo de un Servicio toma initial_quantity de las líneas de la revisión
aprobada del levantamiento inicial, material por material. MV-064, y no el acto de
captura/envío/aprobación del levantamiento, materializa el movimiento `initial` y
el balance si existe un Periodo abierto y todavía no hay movimientos ordinarios.
Por tanto, el servicio de movimientos debe bloquear entradas/salidas ordinarias
del Servicio hasta terminar esa materialización inicial; si no hay Periodo abierto
o hay movimientos previos, la operación se detiene y requiere resolución autorizada.
Una operación transaccional bloquea Servicio, Periodo, levantamiento y líneas,
crea/reutiliza balance por Servicio/Material, registra un movimiento ligado por
`source_lifting_line_id` UNIQUE y establece su saldo. La unicidad más los locks
impiden duplicar por reintento o concurrencia. Si una transacción falla, se
revierten movimiento y balance juntos; se puede repetir la operación completa.
Si ya existe el movimiento ligado a esa línea, una repetición no vuelve a sumar
ni reescribe el balance. Si aparece balance sin ese movimiento, o si lo existente
no concuerda, se rechaza como inconsistencia para conciliación; no se normaliza ni
sobrescribe silenciosamente.
Si ya hay movimientos ordinarios en el primer Periodo, se bloquea la
materialización y se requiere conciliación auditada; nunca se retrofecha ni se
ajusta silenciosamente el saldo.

La cantidad cero aprobada también conserva balance 0, movimiento `initial` de
cantidad 0 y línea del corte con initial/final 0. Esta excepción de tipo `initial`
no cambia la regla de cantidades positivas de los demás movimientos. El initial
establece saldo y llena la columna Inicial; nunca se incluye en Entradas. Ejemplo:
initial 12, entrada 3 → saldo 15 y corte Inicial 12 / Entradas 3 / Final 15.
Con initial 0, entrada 3 → saldo 3 y corte Inicial 0 / Entradas 3 / Final 3.
La omisión de una línea aprobada no equivale a cero.

Al aprobar cada Periodo, el sistema genera una cabecera `maintenance_period_inventories`
y sus líneas desde el saldo/movimientos bloqueados. Es el único snapshot canónico;
una cabecera sin líneas también indica que el corte fue materializado. La creación
es transaccional e idempotente por UNIQUE(maintenance_period_id). Para cada Periodo
posterior aprobado:

~~~text
initial(N+1, material) = final aprobado(N, material)
final(N, material) = initial + entries - exits + adjustments
~~~

Si un material aparece por primera vez en un segundo Periodo por entrada, su
initial es cero, entries es positivo y final queda disponible para el siguiente
reporte. Si final es cero, la línea permanece en el snapshot por trazabilidad.
Material globalmente inactivo o localmente deshabilitado no borra líneas
históricas; las nuevas operaciones se bloquean según la regla a aprobar.

Un Periodo no aprobado no alimenta al siguiente. Si falta el snapshot del Periodo
aprobado anterior, no se abre continuidad: se bloquea la aprobación siguiente o
se exige reparación auditada. Un corte aprobado/cerrado y su snapshot no se
modifican; una diferencia posterior se resuelve con ajuste auditado futuro.

## 11. Servicios simultáneos en una Planta

| Alternativa | Ventaja | Riesgo | Recomendación |
| --- | --- | --- | --- |
| A. Inventarios independientes por Servicio, sin consolidación física. | Cumple RN-INV-001 y no añade otra fuente. | Dos contratos pueden documentar físicamente el mismo material. | Mínimo viable recomendado. |
| B. Independientes más registro físico central de Planta. | Permite conciliación transversal. | Dos saldos oficiales, transferencia y reglas no aprobadas. | No implementar sin regla operativa nueva. |
| C. Físico central y cortes por Servicio. | Vista logística central. | Contradice prioridad de independencia por Servicio y puede ocultar titularidad contractual. | No recomendado para este MVP. |

A evita compartir saldos. No afirma que dos equipos puedan consumir el mismo
material físico: antes de registrar movimientos simultáneos, Dirección debe
definir custodia/asignación de material cuando dos Servicios de la misma Planta
coincidan. Hasta entonces, el sistema debe rechazar o escalar movimientos que
pretendan usar una misma disponibilidad documental sin una política de asignación.

## 12. Integración con MV-062 y reportes

MV-062 permanece como catálogo administrativo de habilitación local. La
aprobación de un levantamiento puede usar PlantMaterial::enable() sólo en servidor
y dentro de la misma transacción que registra la aprobación. Una relación
deshabilitada no debe reactivarse silenciosamente: Jefe confirma explícitamente
o devuelve el levantamiento, decisión pendiente de formalizar.

El reporte presenta Código, Material, Tipo, Unidad, Inicial, Entradas, Salidas,
Ajustes y Final. Las líneas del snapshot del Periodo incluyen identificadores y
snapshots; el PDF no necesita mostrar IDs. N/R aparecen como filas separadas. El
PDF consume las líneas del `maintenance_period_inventory` asociado vía Periodo y
no recalcula contra movimientos posteriores.

## 13. Matriz de escenarios

| Caso | Resultado esperado y elementos |
| --- | --- |
| 1. Primer Servicio | Levantamiento aprobado A/Servicio A crea origen de initial del primer Periodo; balance y movimiento inicial sólo en MV-064. |
| 2. Continuidad | Snapshot del Periodo 1 final 80 alimenta initial 80 del Periodo 2 tras aprobación. |
| 3. Servicio nuevo | Servicio B captura 63; no consulta ni altera balance/snapshot de Servicio A, salvo referencia visual no vinculante. |
| 4. Igual físico posterior | Supervisor vuelve a capturar/confirmar; origen se conserva, no se autopropaga la aprobación anterior. |
| 5. Material nuevo | Movimiento entry del Periodo 2; línea del snapshot del Periodo 2 initial 0, entry positiva, final positivo. |
| 6. Cantidad cero | Línea histórica y snapshot conservan cero; la presentación puede decidir ocultarla sin borrarla. |
| 7. Recobro | Movimiento recovery para material R independiente; no cambia tipo ni convierte material N. |
| 8. Dos Servicios simultáneos | Dos balances documentales; no hay consolidación ni transferencia automática. Riesgo físico requiere política previa. |
| 9. Periodo devuelto | Sin snapshot aprobado que pueda alimentar el siguiente; corrección conserva revisión. |
| 10. Periodo cerrado | Snapshot no se edita; diferencia posterior requiere ajuste auditado en flujo futuro. |
| 11. Planta/Cliente inactivo | Lectura histórica autorizada; nuevas operaciones/correcciones requieren la clasificación pendiente. |
| 12. Dos Supervisores | Se propone un solo borrador inicial por Servicio; lock del encabezado y comparación de revisión hacen que la segunda escritura obsoleta reciba conflicto y no sobrescriba la primera. Confirmación funcional pendiente. |

## 14. Matriz de permisos propuesta

| Operación | Supervisor | Jefe | Administrador | Estado |
| --- | --- | --- | --- | --- |
| Ver inventario de Servicio autorizado | Sí, alcance Servicio | Sí | Sí | Reutilización/Policy pendiente. |
| Crear/corregir/enviar levantamiento | Sí, propio y asignado | No implícitamente | Pendiente | Permiso específico pendiente. |
| Revisar/devolver/aprobar levantamiento | No | Sí | Pendiente | Permiso específico pendiente. |
| Habilitar localmente | No | Sí, al aprobar | Sí | Reautorizar manageMaterials. |
| Registrar movimiento | Sí, materiales autorizados | Sí | Sí | MV-063 y Policy pendientes. |
| Ajustar | No | Sí | Sí | MV-069 y Policy pendientes. |
| Aprobar Periodo/corte (fuente de Reporte recomendada) | No | Sí | Pendiente según matriz oficial | MV-081+; requiere confirmar reutilización del ciclo. |

## 15. ALERTA DE ELEMENTOS SIN USO, REDUNDANCIAS Y RIESGO DE RETRABAJO

No se identificaron elementos sin uso demostrables dentro del alcance inspeccionado.

Hallazgos estáticos, sin recomendación de eliminación:

| Elemento | Ubicación | Clasificación | Evidencia y acción |
| --- | --- | --- | --- |
| maintenance.inventory.* | RolePermissionSeeder | Reservado para actividad futura | No tiene consumidor funcional; MV-063 a MV-072 lo justifican. Conservar. |
| maintenance.report.* | RolePermissionSeeder | Reservado para actividad futura | No hay MaintenanceReport todavía; MV-080 en adelante lo justifica. Conservar. |
| submitted_at, approved_at y estados intermedios de MaintenancePeriod | Modelo/migración/pruebas de Periodo | Estructura vigente sin flujo de revisión | Se reutilizan como fuente única propuesta; se necesita actor o bitácora antes de flujo. No eliminar columnas. |
| inventory_movements y maintenance_period_inventories mencionados en documentos previos | Documentación, no esquema | Diseño futuro | No existen tablas/modelos actuales. Este documento define responsabilidades antes de migrar. |
| plant_materials | Modelo/migración/interfaz MV-062 | Uso actual | Habilitación local; no convertir en tabla de saldo. |

El mayor riesgo de retrabajo es reutilizar plant_materials como saldo o guardar
service_id, plant_id y period_id redundantes en la misma línea sin una regla de
propiedad. La separación propuesta deja Periodo como fuente de aprobación y un
único snapshot por Periodo; el Reporte no replica líneas ni ciclo de estados.

## 16. Correspondencia con Gantt

| MV | Objetivo oficial | Entidad afectada | Dependencia | Decisión pendiente | Riesgo |
| --- | --- | --- | --- | --- | --- |
| 063 | Diseñar movimiento auditable | balances, movements | RN-INV-001/002 | Tipos y precisión | Alto |
| 064 | Entrada inicial trazable | lifting, movement initial | Levantamiento aprobado | Cuándo materializar | Alto |
| 065 | Entradas | movements | 063/064 | Tipos autorizados | Medio |
| 066 | Salidas ligadas a actividad | movements/activity | 063 | Relación actividad/material | Alto |
| 067 | Concurrencia | balances/movements | 063 | Lock MariaDB | Alto |
| 068 | No negativos | balances/movements | 067 | Excepciones | Alto |
| 069 | Ajustes autorizados | movements | 063 | Motivos/aprobador | Medio |
| 070 | Sustitución/recobro | movements | 065/066 | Regla de reutilizable | Medio |
| 071 | Instalación faltante | movements/activity | 066 | Semántica entrada/salida | Medio |
| 072 | Restricción por Planta | Policy y habilitación | 061/062 | Simultaneidad | Alto |
| 073 | Diseñar inventario por corte | `maintenance_period_inventories` + líneas | 063/064/067; aprobación del Periodo | Campos/precisión | Alto |
| 074 | Implementar cierre/continuidad de saldos | Snapshot por Periodo | 073 y lifecycle del Periodo; no depende de Reporte | Política de cortes faltantes | Alto |
| 080 | Diseñar Reporte único por Periodo | `maintenance_reports` | Periodo y snapshot 1:1 existentes | Folio P-04 | Medio |
| 081+ | Envío/revisión/aprobación del corte | Estados del Periodo y artefacto Reporte | 080; reusa ciclo del Periodo recomendado | Confirmación de no aprobación editorial separada | Alto |
| 087 | Reenvío y bitácora | `maintenance_period_events` | Flujo de Periodo en 081+ | Campos mínimos de comentario/evento | Medio |
| 092 | Tabla de inventario por corte | Lee líneas del snapshot canónico | 073/074/080 | Formato final | Medio |

Brecha: el Gantt no contiene una MV explícita para captura, devolución y aprobación
del levantamiento inicial. Se propone registrar una actividad adicional sin
renumerar ni cambiar fechas: “Propuesta posterior a MV-062: implementar
levantamiento inicial y revisión por Servicio”, dependiente de este diseño y antes
de MV-064.

## 17. Decisiones pendientes

1. Precisión, unidades fraccionables y observaciones obligatorias.
2. Máximo de levantamientos iniciales activos por Servicio y coordinación de dos
   Supervisores asignados.
3. Permisos concretos para capturar/revisar/aprobar levantamientos.
4. Tratamiento de plant_material deshabilitado al aprobar.
5. Política física para dos Servicios simultáneos en una Planta.
6. Confirmar el bloqueo si el primer Periodo ya tiene movimientos antes de crear
   el initial y aprobar el flujo de conciliación auditada.
7. Confirmar Periodo como única fuente de aprobación frente a un ciclo editorial
   separado, y persistir actor/motivo mediante columnas o bitácora durable.
8. Aprobar versionado de líneas, un borrador inicial por Servicio y control de
   concurrencia optimista entre Supervisores.
9. Formato definitivo de folio P-04 y catálogo definitivo de tipos de movimiento.

## 18. Orden, aceptación y conclusión

Antes de cualquier migración deben aprobarse las decisiones pendientes. La
secuencia recomendada respeta las actividades y fechas actuales del Gantt: MV-063
diseña movimientos/saldos; la actividad de levantamiento propuesta se incorpora
antes de MV-064; MV-064 materializa el initial idempotente; MV-065 a MV-072 cubren
movimientos; MV-073 diseña snapshot por Periodo; MV-074 implementa snapshot y
continuidad con el ciclo del Periodo; MV-080 crea el Reporte 1:1 consumidor; MV-081+
envía/revisa/aprueba usando el estado fuente del Periodo recomendado.

Criterios de aceptación de implementación futura:

- Un Servicio nuevo inicia con su propio levantamiento aprobado, incluso si la
  Planta tiene histórico de otros Servicios.
- El primer snapshot de Periodo usa sólo ese inicial; cada siguiente usa el final
  aprobado previo del mismo Servicio.
- No hay transferencias automáticas entre Servicios o Plantas.
- N/R, movimientos y snapshots de Periodo son independientes e históricos.
- El Reporte consume el snapshot inmutable aprobado; un corte cerrado no se reescribe.
- Las transacciones rechazan conflicto, acceso manipulado y saldo negativo.

Conclusión: las cuatro contradicciones quedan resueltas como propuesta coherente,
sin cambios en esquema ni datos. El modelo todavía no es definitivo/aprobado:
faltan las confirmaciones explícitas de la sección 17. No iniciar migraciones ni
MV-063 hasta recibirlas.

## 19. CIERRE-INVENTARIO-01 — consolidación aprobada y bloqueos MV-063 — 2026-12-09

Esta sección registra la aclaración posterior del responsable y prevalece sobre
cualquier formulación anterior de este documento que contradiga la selección
editorial confirmada. No convierte las propuestas de esquema o aprobación de las
secciones anteriores en decisiones aprobadas.

### Reglas confirmadas

- Inventario operativo/documental por Servicio/Material; N y R separados;
  Planta derivable del Servicio; `plant_materials` sólo habilita material en
  Planta. No se copia saldo entre Servicios. RN-INV-001 sustituye el alcance de
  propietario de RN-013 para este MVP, no las reglas de condición, sustitución o
  recobro.
- El final aprobado de un Periodo es el inicial del Periodo consecutivo siguiente
  del mismo Servicio; se preserva el histórico aprobado (RN-INV-002).
- Esteban decide qué actividades ejecutadas se muestran al cliente: cero, algunas
  o todas, con orden editorial. Una exclusión/deselección no cambia ni elimina
  actividad, avance, estado, evidencia, cantidad, movimientos o saldos.
- Todos los movimientos válidos del Periodo forman el inventario reportado, aun
  si una actividad relacionada no aparece en el PDF. La selección editorial no
  filtra inventario ni modifica sus saldos.
- La aprobación congela la selección, el corte de inventario y los datos
  necesarios para reproducir el artefacto. La identidad del aprobador, fecha y
  acción deben quedar auditadas en la primera implementación de aprobación; no
  puede aplazarse esa auditabilidad hasta MV-087. El PDF oficial aprobado no cambia.

### Selección exacta por Periodo (propuesta de persistencia)

Inspección del código actual: `MaintenanceActivity` identifica trabajo lógico por
Servicio y no lleva FK al Periodo; `MaintenanceActivityProgress` sí lleva
`maintenance_period_id`. El modelo y las pruebas permiten que una actividad
acumule avances en Periodos distintos. Por eso una relación del Reporte solo con
`maintenance_activity_id` podría expandir indebidamente otros cortes.

La propuesta mínima es que cada selección del reporte identifique expresamente
uno o más avances (`maintenance_activity_progress_id`) pertenecientes al Periodo
del Reporte y guarde su orden editorial. El render puede agruparlos bajo la
actividad correspondiente. Para reproducibilidad, el artefacto aprobado debe
congelar los campos mostrados que podrían cambiar, además del identificador fuente
para trazabilidad. Se debe validar la pertenencia Reporte→Periodo→avance→Servicio
en servidor y no confiar en IDs enviados por interfaz. No está aprobado aún el
nombre/estructura física de la tabla de selección ni el detalle de snapshots.
La selección de hallazgos seguirá restringida al Servicio/Periodo del Reporte;
no modifica ni elimina hallazgos o evidencias.

RC-022 confirma un Reporte por Periodo. Es propuesta, no decisión confirmada,
reutilizar la aprobación de `MaintenancePeriod` y dejar Reporte como artefacto sin
estado propio. RN-021 y RN-024 confirman la selección y aprobación de Esteban,
pero no resuelven por sí solas si el estado de Periodo es también el estado del
documento. No deben duplicarse aprobaciones por inercia ni declararse resuelto el
conflicto sin confirmación funcional.

### Inventario y Reporte

El único snapshot canónico por Periodo continúa siendo recomendación: cabecera y
líneas vinculadas al Periodo; el Reporte 1:1 lo consulta y no replica inventario.
Ese snapshot contiene todos los materiales/movimientos válidos del Periodo,
incluidas salidas ligadas a actividades que Esteban excluya del PDF. La selección
editorial solo filtra la sección de actividades/fotos del documento. Fotos
operativas no seleccionadas siguen almacenadas y disponibles en su histórico.

### MV-064 y secuencia de esquema

Sin alterar los IDs oficiales ni sus fechas, se proponen los paquetes técnicos:
064-A estructura versionada y envío del levantamiento; 064-B revisión,
devolución y aprobación; 064-C materialización inicial atómica/idempotente. La
FK propuesta `inventory_movements.source_lifting_line_id` requiere que la tabla
de líneas del levantamiento exista antes de aplicar la migración de movimientos.
Así, aunque MV-063 conserva su precedencia como diseño, su migración que declare
esa FK queda técnicamente condicionada a 064-A o a una secuencia de migraciones
aprobada antes de escribir esquema. No se cambia el Gantt.

### Bloqueos para esquema MV-063

MV-063 puede continuar como diseño conceptual, pero no está listo para migración.
Decisiones que afectan directamente el contrato físico/validaciones pendientes:

1. Precisión, fraccionamiento, redondeo y compatibilidad de unidad para cantidades
   de movimiento, saldo y snapshot.
2. Catálogo final de tipos y semántica de signo/impacto por tipo, especialmente
   `adjustment`; la positividad general, excepción `initial = 0` y registro de
   recobro deben expresarse sin interpretaciones ambiguas.
3. Secuencia y FK a la línea aprobada de levantamiento descrita arriba.
4. Qué hacer si existen movimientos ordinarios antes de materializar el primer
   inventario; si se confirma bloqueo y conciliación, se requieren criterios para
   esa conciliación. La regla de initial cero también requiere aprobación expresa.

Custodia en Servicios simultáneos de una Planta y exigencia de habilitación local
son bloqueos del flujo de operación/autorización de MV-064…072, no del concepto
de dueño Servicio/Material. Confirmar decisiones antes de esa implementación.
Los detalles de selección editorial y la frontera de aprobación Periodo/Reporte
bloquean diseño/flujo MV-080/081+, pero no son por sí mismos bloqueos del esquema
base de movimientos MV-063.

### Dependencias Gantt y estado

El Gantt no se editó. En su corte actual, MV-063/MV-064 estaban fechadas el 7 de
diciembre y MV-065 el 8 de diciembre; al 9 de diciembre todas figuran `Por
iniciar`, por lo que hay desfase verificable. No hay base para cuantificar el
esfuerzo de recuperación ni para cambiar fecha final. No se registran nuevas MVs
oficiales; 064-A/B/C son desgloses técnicos sugeridos.

No se detectó redundancia que autorice borrar una estructura existente. Para el
diseño futuro, evitar tablas de líneas de inventario tanto en Periodo como en
Reporte; evitar estado/aprobación duplicados salvo decisión expresa; la bitácora
de la primera transición de aprobación debe existir desde que esa transición se
implemente, aunque la MV-087 complete después la gestión de reenvíos.

**Conclusión para MV-063:** listo para verificación/diseño conceptual, no listo
para fijar ni aplicar el esquema de migración. Aclarar con el responsable los
cuatro bloqueos de esquema numerados; mantener en espera las decisiones de
custodia/habilitación para operaciones y de ciclo Reporte/Periodo para MV-080+.

