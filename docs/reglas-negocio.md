# Reglas de negocio — índice operativo (no sustituye el PDF)

Referencias: [instrucciones](../AGENTS.md), [dominio](../.ai/rules/kpgroup-domain.md), [decisiones](decisiones-tecnicas.md), [plan operativo](../PLANS.md) y [estado](estado-proyecto.md).
Fuentes: `fuentes/Reglas_Negocio_Mantenimiento_Vias_KPGroup.pdf` (RN-001 a RN-026, RC-001 a RC-035) y documentación funcional v1.1. Para implementación leer el texto original de cada regla.

## RN-001…RN-008 — servicios/actividades
- RN-001 asignaciones de supervisores simultáneas y con vigencias superpuestas.
- RN-002 frecuencia semanal/quincenal/mensual/sin reporte.
- RN-003 toda actividad, hallazgo y movimiento asociado a periodo vigente.
- RN-004 ubicaciones tramo o cambio conforme al concepto.
- RN-005 vía con tramos; cambios de inicio/fin pueden ser referencias.
- RN-006 programada o desviación por cliente/supervisor.
- RN-007 ejecución multidiaria.
- RN-008 evidencia de toda actividad completada; solo fotos seleccionadas en PDF.

## RN-009…RN-017 — inventario
- RN-009 salida nuevo reduce saldo nuevo; RN-010 recobro solo si reutilizable.
- RN-011 sustitución: salida nuevo + entrada recobro opcional independiente.
- RN-012 instalación de faltante: salida sin recobro.
- RN-013 fuente original: saldo por Planta/Material/condición. RN-INV-001,
  aclaración aprobada el 2026-12-09, sustituye para el MVP el propietario del
  saldo: Servicio/Material; conserva N y R separados, con Planta derivada del
  Servicio. `plant_materials` es sólo habilitación local. No hay transferencia
  automática entre Servicios. RN-014 / RN-INV-002: el final aprobado del Periodo
  anterior pasa al inicial del siguiente consecutivo del mismo Servicio.
  FIX-AUD-INVENTARIO-01 propone un snapshot único por Periodo consumido por el
  Reporte 1:1, sin duplicar líneas; su estructura y la frontera de aprobación
  Periodo/Reporte siguen pendientes de confirmación.
- RN-015 trazabilidad de actor/fecha/material/condición/cantidad/actividad opcional.
- RN-016 alta y habilitación solo Esteban/Admin; RN-017 supervisor mueve existentes autorizados.

## RN-018…RN-026 — hallazgos/reportes/histórico
- RN-018 fecha de detección original; RN-019 fecha resolución separada.
- RN-020 reporte interno contiene toda operación; RN-021 Esteban selecciona
  actividades y hallazgos relevantes para el PDF; RN-022 exclusiones no borran
  histórico. Aclaración aprobada 2026-12-09: la selección puede ser de cero a
  todas, permite ordenar y no altera captura, avances, estado, evidencia,
  cantidades, inventario ni saldos. Si una actividad tiene avances en varios
  Periodos, la selección del corte debe limitarse a los avances del Periodo del
  Reporte, no a toda la actividad. Todo movimiento válido del Periodo entra al
  inventario aunque la actividad relacionada se omita del PDF.
- RN-023 folio único por corte estable durante correcciones; RN-024 el PDF final
  es oficial tras aprobación de Esteban. La mecánica que vincula esa aprobación
  con el estado de MaintenancePeriod es propuesta, no confirmada.
- RN-025 sin stock negativo por defecto y ajustes autorizados; RN-026 catálogos históricos se desactivan sin borrar.

## RC — puntos de control a revisar en PDF
- RC-001…RC-007: estructura, vigencias, permisos por servicio, conceptos/programa y ubicación.
- RC-008…RC-015: productos, autorización por planta, saldos, transacciones, correcciones y corte congelado.
- RC-016…RC-021: fotografías, GCS, selección, hallazgos y criticidad pendiente.
- RC-022…RC-028: un reporte/periodo, reenvíos, croquis, PDF, aprobación, folio pendiente.
- RC-029…RC-035: estados, auditoría, restricciones, integridad y autorización.

## Criterios AC
AC-01 acceso por asignación; AC-02 evidencia actividad completada; AC-03 ubicaciones; AC-04 no negativos; AC-05 permisos alta materiales; AC-06 recobro independiente; AC-07 fecha original hallazgo; AC-08 traslado inventario; AC-09 selección no borra histórico; AC-10 folio fijo; AC-11 PDF persistente; AC-12 no borrado físico catálogos relacionados.

**No inventar pendientes:** P-01 subopciones, P-02 criticidad, P-03 límite fotos PDF, P-04 folio definitivo, P-05 planta piloto, P-06 inventario piloto. RC-007 indica tensión entre `either`/`none` del catálogo y RN-004: escalar antes de implementar.

## MV-027 — autorización por Servicio vigente — 2026-11-10

Aprobación: responsable del proyecto, solicitud «KP GROUP — MV-027 — Aplicar autorización por servicio vigente»; fuentes contrastadas: v1.1 §§2, 4/RN-001, 9.1, 13 y AC-01. Esta decisión sustituye la restricción administrativa provisional de MV-023.

Una misma asignación debe cumplir `user_id = usuario autenticado`, `maintenance_service_id = Servicio`, `active = true`, `start_date <= hoy` y (`end_date IS NULL` o `end_date >= hoy`). Hoy se calcula en `config('app.timezone')`, actualmente **UTC**, sin parámetro del navegador. Ambos límites son inclusivos; se admite un día completo. No se combinan filas ni se concede acceso a otros Servicios por compartir Planta o Cliente.

| Rol / condición | Listado y consulta | Administración | Nuevas operaciones |
|---|---|---|---|
| Administrador o Jefe, permiso `maintenance.service.view` | Todos los Servicios, cualquier estado | Crear/editar/transiciones requieren además `maintenance.service.manage` | Requieren permiso de acción, Servicio `active` y condiciones de la operación |
| Supervisor, permiso de consulta y asignación vigente habilitada | Solo Servicios asignados, cualquier estado | Denegada, incluso con permiso manage | Requieren además permiso de acción, Servicio `active` y condiciones de la operación |
| Supervisor sin asignación vigente habilitada | Listado vacío; registro ajeno denegado | Denegada | Denegadas |
| Sin permiso de consulta o sin rol admitido; invitado | Denegada | Denegada | Denegadas |

La precedencia administrativa se conserva cuando concurren varios roles del guard `web`. Ninguna asignación concede roles ni permisos. El borrado, restauración y borrado definitivo siguen denegados para todos.

La consulta no depende del estado del Servicio: `planned`, `active`, `completed` y `cancelled` son consultables dentro del alcance. Solo `active` satisface el requisito de estado para nueva operación; un Cliente inactivo impide nuevas operaciones conforme a la regla de dominio existente. No se añade contención por fechas del Servicio ni bloqueo adicional de consulta por inactividad de infraestructura. Los Periodos y validaciones particulares deberán comprobarse en cada módulo futuro; este bloque no implementa capturas.

Vencer, deshabilitar o perder el rol/permiso restringe el acceso en la siguiente petición sin borrar histórico ni cambiar estados. No existe excepción aprobada de consulta histórica para asignaciones vencidas: permanece pendiente de decisión funcional.

## MV-029 — Periodo operativo y validaciones estructurales — 2026-11-10

Según v1.1 §§3.1/7/8/13, RN-003, RN-014 y RC-013/022/030, un Periodo pertenece al Servicio y representa su corte operativo, compartido por los Supervisores autorizados. Sus asignaciones no crean periodos ni les dan propiedad individual. El inventario final cerrado será la base del inicial siguiente conforme a RN-014; aquí se conserva la estructura, sin implementar ese arrastre.

Se implementan inicio y fin obligatorios, Servicio y creador existentes, estado del conjunto documentado y fechas opcionales de envío/aprobación/cierre. `open` es un estado del proceso, no un intervalo sin fin. No se agregan numeración, folio, active ni observaciones. El borrado Eloquent se rechaza para preservar histórico; FKs restringen el borrado de Servicio y creador.

Aclaración expresa del responsable para MV-029: **fin ≥ inicio**, admitiendo un día para no quincenales. La regla aprobada de quincenas de 15 días inclusivos desde el inicio del Servicio sigue vigente; su validación de duración/anclaje/continuidad se realizará en **MV-030, al abrir**. MV-029 no genera calendarios ni valida todavía esa política de apertura.

No se deciden reglas generales de solapamiento, huecos, contención al Servicio, últimos cortes parciales, periodicidad none, cortes semanales/mensuales o correcciones históricas. La ausencia de una restricción en persistencia no aprueba la operación. Futuras lecturas y escrituras deben autorizar al Servicio padre conforme a MV-027, exigir permiso de acción y, para nueva operación, estado operativo y reglas particulares. Crear un Periodo o figurar como creador no concede acceso ni asignación.

## MV-030 — apertura y cierre base — 2026-11-11

Reglas confirmadas expresamente por el responsable del proyecto:

- Abrir exige Servicio activo, Cliente activo, permiso `maintenance.period.manage` y acceso al Servicio. Inicio/fin obligatorios, fin ≥ inicio, límites de vigencia respetados. Duplicados y solapamientos inclusivos se rechazan dentro del mismo Servicio; distintos Servicios admiten las mismas fechas.
- Semanal, mensual y sin reporte admiten fechas manuales, un solo día, duración variable y huecos; no se generan cortes. Quincenal exige exactamente 15 días inclusivos, primer inicio igual al inicio del Servicio y siguientes sin huecos desde el fin anterior + 1 día. No son mitades del mes. Se bloquea todo corte que rebase el fin del Servicio; el último parcial continúa pendiente y no se acorta automáticamente.
- La apertura registra `open` y al usuario creador; no crea ni cambia asignaciones de Supervisores.
- Cerrar exige un Periodo `approved` todavía no cerrado, el mismo permiso de gestión y acceso al Servicio. Se admite expresamente aunque el Servicio esté finalizado/cancelado o el Cliente esté inactivo. Esta excepción solo afecta al cierre existente y no elimina el requisito de asignación vigente para Supervisores. La matriz de permisos no cambia: Supervisor no obtiene gestión por defecto.
- El cierre registra estado `closed` y fecha/hora, conserva aprobación e histórico y rechaza duplicados sin sobrescribir la fecha original. Guardar cambios Eloquent sobre un Periodo cerrado se rechaza, incluso si el objeto fue leído antes del cierre.
- Apertura/cierre son transaccionales y revalidan dentro del bloqueo del Servicio. No aprueban, habilitan captura, generan periodos siguientes, consolidan inventarios ni emiten reportes.

Esta sección precisa los pendientes históricos de MV-029; siguen pendientes los cortes parciales, correcciones/reapertura y cambios de frecuencia/anclaje sobre histórico. Implementación y límites técnicos: decisiones-tecnicas, sección MV-030.

## MV-031 — categorías de actividad — 2026-11-11

El catálogo global permite reutilizar una categoría entre Servicios sin compartir ni generar automáticamente su planificación. Administrador y Jefe de supervisores pueden crear, consultar, editar, activar y desactivar; Supervisor solo consulta categorías activas. Los permisos son específicos del catálogo (`maintenance.activity-category.view/create/update`), y los permisos de captura de actividades no sustituyen esa autorización.

El nombre es obligatorio, se recortan espacios exteriores, admite hasta 100 caracteres y es único a nivel global. Descripción es opcional; el orden es entero no negativo. Las categorías inactivas se conservan para histórico y no aparecen en la consulta operativa del Supervisor. La aplicación no ofrece eliminación física. No se crean relaciones con Periodos ni actividades hasta sus módulos respectivos.

## MV-032 — conceptos, subopciones y unidades — 2026-11-11

Un concepto pertenece a una categoría; una subopción pertenece a un concepto. Las relaciones son jerárquicas y no obligan a que cada concepto tenga subopciones. El mismo nombre puede repetirse en categorías o conceptos distintos, pero no dentro del mismo padre. Conceptos, subopciones y unidades pueden activarse/desactivarse y conservan sus referencias históricas; no se eliminan físicamente.

Administrador y Jefe de supervisores administran los tres catálogos con permisos específicos. Supervisor solo consulta registros activos y no adquiere administración mediante `maintenance.activity.update` ni permisos equivalentes de captura. Las unidades se consultan como catálogo global independiente; no se asignan automáticamente a conceptos ni se crean actividades al registrar cualquiera de estos catálogos.

## MV-032-A — códigos oficiales y unidad predeterminada — 2026-11-12

Un concepto puede conservar un código oficial opcional de hasta 30 caracteres, tratado siempre como texto y sin generar valores automáticamente. Se recortan solo los espacios exteriores y se preservan los ceros significativos. Cada concepto puede referenciar una única unidad predeterminada del catálogo global, también opcional para conservar registros existentes. Las nuevas asignaciones requieren una unidad activa; si una unidad ya vinculada se desactiva, la referencia se conserva y sigue disponible para consulta administrativa.

No se establece unicidad para el código: el archivo oficial requerido no está disponible y la fuente comprobable no define si el código es global o depende de la categoría. No se crean unidades, conceptos, actividades, inventarios ni snapshots automáticos. Un futuro módulo de actividades deberá conservar el código y unidad efectivamente utilizados mediante el mecanismo histórico que se apruebe entonces.
