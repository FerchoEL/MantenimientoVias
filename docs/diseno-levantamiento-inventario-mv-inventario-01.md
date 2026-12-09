# MV-INVENTARIO-01 — Diseño de levantamiento, revisión y aprobación de inventario por Planta

Fecha: 2026-12-09. Estado: diseño para revisión; no autorizado para implementación.

## Resumen ejecutivo

K&P Group necesita que un Supervisor registre un conteo físico durante un Servicio asignado, aun si el material no está habilitado previamente en la Planta. El conteo no debe alterar existencias, movimientos ni configuración local como borrador o envío. Un Jefe de supervisores lo revisará y aprobará; sólo entonces podría habilitarse el material para la Planta y conservarse la cantidad física para el flujo posterior de inventario.

Se recomienda un modelo combinado: el primer conteo aprobado es evidencia del inventario inicial; los posteriores son conciliaciones físicas vinculadas a un Periodo. Ninguno sobrescribe un saldo ni genera un movimiento por sí solo. La conversión de diferencias a entrada inicial, ajuste o cierre pertenece a MV-063--MV-074, con su propia trazabilidad.

Esto preserva RN-003, RN-013, RN-014 y RN-015: los movimientos futuros se vinculan a un Periodo, el saldo será por Planta/Material/condición, los cortes quedarán congelados y las correcciones serán auditables.

## Situación actual comprobada

| Elemento | Hecho actual | Implicación |
| --- | --- | --- |
| materials | Catálogo global con código KP, grupo, tipo N/R, unidad y estado. | Única identidad; Nuevo y Recobro son materiales independientes. |
| plant_materials | Habilitación local única con is_enabled; no tiene cantidades ni saldo. | Un borrador no debe modificarla. |
| Servicio/Periodo | Un Servicio pertenece a Planta; Periodo pertenece al Servicio y es el corte. | El levantamiento se contextualiza por Servicio y Periodo, sin copiar Planta o Cliente. |
| Asignación | La consulta del Supervisor depende de una asignación vigente. | Se revalida el alcance en servidor en cada transición. |
| Inventario | Hay permisos base, pero no tablas de saldos ni movimientos. | No se puede inferir existencia de plant_materials. |

La aplicación ya utiliza transacciones y bloqueos para operaciones de dominio. PlantMaterial::enable() bloquea material y reautoriza; sólo una aprobación autorizada podrá reutilizar ese mecanismo.

## Alcance confirmado

- El levantamiento ocurre dentro de un Servicio autorizado, para su Planta y un Periodo operativo.
- Supervisor: crea, guarda, envía y corrige sus borradores; no administra el catálogo maestro ni las habilitaciones de Planta.
- Jefe: revisa, aprueba o devuelve a corrección. No aprueba su propio levantamiento si también pudiera capturar en un futuro.
- Materiales: catálogo global activo, búsqueda por código/nombre y contexto de grupo, N/R y unidad.
- El conteo físico no equivale a movimiento ni reemplaza el saldo histórico.

Quedan fuera de esta MV: migraciones, modelos, recursos Filament, permisos, movimientos, Kardex, saldos, modificación de plant_materials y datos operativos.

## Flujo y estados propuestos

~~~text
Supervisor asignado
  Servicio autorizado + Periodo abierto
  → borrador → envío

Jefe autorizado
  → revisión → devolución a corrección, o aprobación

Inventario posterior
  → comparación contra saldo calculado
  → entrada inicial / ajuste / cierre mediante movimientos auditados
~~~

No se recomienda persistir under_review: abrir una pantalla no es una transición durable. Si después se necesita, debe ser un evento, no un estado.

| Estado | Actor que escribe | Acciones | Resultado |
| --- | --- | --- | --- |
| draft | Creador Supervisor | Editar renglones, guardar, enviar. | Sin efecto oficial. |
| submitted | Jefe | Devolver o aprobar. | Supervisor no modifica. |
| returned | Creador Supervisor | Corregir y reenviar. | Conserva el comentario de revisión. |
| approved | Ninguno en operación ordinaria | Sólo consulta. | Inmutable. |

Transiciones: draft → submitted, submitted → returned, returned → submitted, submitted → approved. Cada una genera un evento inmutable con actor, fecha, estados anterior/posterior, revisión y comentario (obligatorio al devolver). Rechazo definitivo, cancelación y reapertura no se proponen sin aprobación.

Cada reenvío incrementa una revisión lógica. Se debe preservar qué renglones revisó el Jefe; actualizar los renglones vigentes sin historial perdería evidencia.

## Matriz de responsabilidades

| Operación futura | Supervisor asignado | Jefe | Administrador |
| --- | --- | --- | --- |
| Consultar catálogo activo dentro del levantamiento | Sí, lectura. | Sí. | Sí. |
| Crear/editar/enviar | Sí, sólo propio draft/returned. | No por sustitución implícita. | Pendiente. |
| Consultar levantamientos | Propios del Servicio autorizado. | Los sujetos a revisión. | Según alcance administrativo. |
| Devolver/aprobar | No. | Sí. | Pendiente confirmación funcional. |
| Habilitar material de Planta | No. | Sólo al aprobar, reautorizado. | Ya existe administración local. |
| Modificar saldo/mover material | No mediante levantamiento. | No mediante levantamiento. | Fuera de MV. |

Los permisos actuales maintenance.inventory.view, .move y .adjust no distinguen captura, revisión y aprobación. Antes de implementar debe decidirse si se reutilizan mediante Policy de alcance o se agregan permisos explícitos de levantamiento. No se concede maintenance.plant-material.manage al Supervisor.

## Modelo conceptual propuesto

~~~mermaid
erDiagram
    MAINTENANCE_SERVICES ||--o{ INVENTORY_COUNTS : contextualiza
    MAINTENANCE_PERIODS ||--o{ INVENTORY_COUNTS : corta
    USERS ||--o{ INVENTORY_COUNTS : crea
    INVENTORY_COUNTS ||--o{ INVENTORY_COUNT_LINES : contiene
    MATERIALS ||--o{ INVENTORY_COUNT_LINES : identifica
    INVENTORY_COUNTS ||--o{ INVENTORY_COUNT_EVENTS : audita
    USERS ||--o{ INVENTORY_COUNT_EVENTS : ejecuta
~~~

Estos nombres son propuestas, no tablas autorizadas. La Planta se deriva del Servicio y se valida que Periodo y Servicio coincidan.

| Entidad propuesta | Datos y restricciones conceptuales |
| --- | --- |
| inventory_counts | Servicio, Periodo, creador, estado, revisión, counted_at, envío/aprobación y observación general. counted_at (hecho físico) es distinto de created_at (registro). |
| inventory_count_lines | Encabezado, material, cantidad física no negativa, observación y único por encabezado/material. Conserva instantánea de código, descripción, grupo, tipo y unidad al enviar/aprobar. |
| inventory_count_events | Encabezado, revisión, acción, actor, fecha, comentario y estados anterior/posterior; sólo inserción. |

La FK a Material preserva integridad; la instantánea preserva el reporte histórico si se renombra catálogo o unidad. Los renglones deben versionarse por revisión o conservar una instantánea por evento; se recomienda versionarlos, porque se consultan y auditan mejor.

## Validaciones propuestas

| Regla | Estado |
| --- | --- |
| Material activo, sin duplicado en la revisión. | Propuesta consistente con MV-060. |
| Planta/Cliente activos, Servicio activo, Periodo abierto, perteneciente al Servicio y que contiene counted_at. | Propuesta necesaria para nueva operación. |
| Supervisor asignado; actor y Servicio resueltos en servidor. | Propuesta; no confiar en IDs Livewire. |
| Cero válido; negativo rechazado. | Confirmado por la solicitud. |
| Decimal sólo si la unidad lo admite. | Pendiente: unidades no modelan fracción ni precisión. |
| Observación obligatoria para cero o diferencia. | Pendiente de Dirección. |
| Material inactivo no entra en una revisión nueva; histórico sigue consultable. | Propuesta consistente con historial. |
| Borrador/envío no habilita ni mueve. | Confirmado por la solicitud. |

No se debe elegir precisión decimal sin confirmar unidades fraccionables, número de decimales y regla de observaciones.

## Catálogo global y plant_materials

El selector debe consultar materials activos y buscar en la base por código/nombre. No se limitará a PlantMaterial::availableFor($plant), porque eso impediría levantar material encontrado pero no habilitado. El estado local se muestra sólo informativamente.

Al aprobar, una transacción bloquea y revalida Servicio, Periodo, Planta, Materiales y relaciones locales afectadas:

1. Si no existe la relación local, el Jefe puede habilitarla.
2. Si ya está habilitada, no se modifica.
3. Si está deshabilitada, no se reactiva silenciosamente: la recomendación es confirmación explícita del Jefe y registro del efecto.
4. Si el material se inactivó globalmente antes de aprobar, se devuelve o rechaza toda la aprobación; nunca se habilita.

El punto 3 es una propuesta pendiente; protege una baja administrativa previa.

## Inventario inicial, periódicos y movimientos

| Alternativa | Ventaja | Riesgo |
| --- | --- | --- |
| A. Inicial sólo por Servicio | Simple con un Servicio. | Duplica/contradice saldo con Servicios simultáneos. |
| B. Conteo por Periodo | Alineado a cortes y reportes. | No explica primera existencia y no puede sobrescribir saldo. |
| C. Combinada — recomendada | Línea base y conciliaciones por Periodo. | Requiere decidir cómo aprobar diferencias. |

La alternativa C propone:

- Saldo futuro único por Planta/Material/condición, no por Servicio, conforme a RN-013. Servicio y Periodo son contexto, autorización y reporte.
- Primer conteo aprobado: evidencia para una entrada inicial futura, que MV-064 crea de forma explícita y trazable, no como efecto implícito de aprobación.
- Conteo posterior: evidencia física de corte contra saldo calculado. Una diferencia exige ajuste autorizado futuro, no actualización directa.
- Cierre: inventario congelado conserva movimientos aprobados y conciliación aprobada, sin reescribir cortes anteriores; RN-014 trasladará el cierre al siguiente corte del mismo Servicio/Planta.

Entradas, salidas, instalación, retiro, recobro y ajuste cambian saldo. El levantamiento sólo declara cantidad encontrada; no crea movimientos al guardar ni al enviar.

## Seguridad, concurrencia y trazabilidad

- Reautorizar cada acción. IDs, ruta y estado procedentes de Livewire no son autoridad.
- Consultar el Servicio dentro del alcance del actor y validar explícitamente Planta/Cliente activos, Servicio activo, Periodo y asignación.
- Bloquear encabezado en envío/devolución/aprobación y las relaciones locales en aprobación; transacción completa para evitar habilitaciones parciales.
- Rechazar conflictos de revisión con mensaje comprensible; el índice no sustituye el bloqueo.
- Impedir autoaprobación y conservar creador, actor de eventos y fechas.
- Tras aprobar, bloquear edición/borrado ordinarios; corrección posterior exige otro flujo explícito.
- Integrar el Supervisor al panel operativo y al Servicio autorizado, nunca al panel administrativo de Plantas.

## Propuesta de interfaz

**Supervisor:** Mis servicios → Servicio asignado → Inventario → Nuevo levantamiento. Identifica Servicio, Cliente, Planta, Periodo y fecha. Usa búsqueda remota por código/descripción, agrega renglones con cantidad y observación, muestra estado local y permite Guardar borrador o Enviar. No usa una lista completa en memoria ni habilita materiales.

**Jefe:** Servicios → Levantamientos pendientes → Revisar. Ve contexto, revisión, renglones históricos, estado local y bitácora. Sólo Solicitar correcciones (comentario obligatorio) o Aprobar; la aprobación indica materiales a habilitar y exige confirmar cualquier reactivación local.

## Riesgos y decisiones pendientes

1. Confirmar si Administrador también aprueba o si es exclusivo del Jefe/Esteban.
2. Aprobar el tratamiento de relación local deshabilitada (confirmación explícita recomendada).
3. Definir unidades fraccionables, precisión y observaciones para cero/diferencia.
4. Precisar condición de RN-013 frente a MaterialType N/R; no presumir que N/R agote toda condición futura.
5. Definir simultaneidad de levantamientos/Servicios para la misma Planta/Periodo.
6. Definir correcciones en Periodos cerrados y resolución de diferencias.
7. Determinar necesidad de rechazo definitivo, cancelación o reapertura.
8. Clasificar borradores enviados si Cliente o Planta se desactivan.

## Orden recomendado

1. Aprobar este diseño, permisos y reglas de cantidad.
2. MV-063: movimiento auditable y separación conteo/movimiento.
3. MV-064: entrada inicial trazable, si se aprueba su efecto.
4. MV-065--MV-072: movimientos, ajuste, recobro, restricciones y concurrencia.
5. MV-073--MV-074: inventario por corte y continuidad.
6. Implementar captura/revisión con pruebas de alcance, historial, transacción, duplicados y concurrencia.

No se marca ninguna MV futura como terminada. La aprobación del diseño debe preceder a migraciones o pantallas para impedir que un conteo físico se convierta accidentalmente en saldo, movimiento o permiso administrativo.

