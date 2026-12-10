# MV-059 — Diseño del catálogo global de materiales

Fecha: 2026-12-07. MV-059 documentó el diseño; MV-060 implementó el maestro
`materials`, su Policy y Resource administrativo, y MV-061 modeló la relación
local `plant_materials`. Siguen fuera del alcance el importador operativo,
existencias, movimientos e interfaz de administración por Planta.

## Decisiones aprobadas

El catálogo maestro de K&P Group es global y es la única fuente de identidad de
material. No contiene existencias ni decide qué materiales utiliza una Planta.

Cada código KP es un material independiente. En particular, Nuevo (`N`) y
Recobro (`R`) no son estados convertibles ni variantes automáticas: KP001 y KP018
pueden compartir descripción, pero son materiales distintos; ambos pueden estar
habilitados, deshabilitados o ausentes de una Planta de forma independiente.

El catálogo operativo de una Planta es una relación con el catálogo maestro, no
una copia de códigos, descripciones, grupos, tipos ni unidades. Sus tres estados
son:

| Estado | Relación Planta–Material | Uso ordinario nuevo |
| --- | --- | --- |
| No agregado | No existe fila de relación. | No disponible. |
| Agregado y habilitado | Existe la relación con `is_enabled = true`. | Disponible, sujeto a las reglas futuras de inventario. |
| Agregado y deshabilitado | Existe la relación con `is_enabled = false`. | No disponible. Se conserva el histórico. |

Deshabilitar no borra la relación, existencias ni movimientos, ni genera ajustes,
transferencias o movimientos. Reactivar actualiza la misma relación; no inserta
otra. Las acciones de una Planta no cambian ninguna otra Planta.

## Diseño conceptual

```mermaid
erDiagram
    PLANTS ||--o{ PLANT_MATERIALS : habilita
    MATERIALS ||--o{ PLANT_MATERIALS : se_selecciona_en
    MAINTENANCE_UNITS ||--o{ MATERIALS : mide

    MATERIALS {
        bigint id PK
        varchar code UK
        varchar name
        bigint material_group_id FK
        char type
        bigint unit_id FK
        boolean is_active
    }
    PLANT_MATERIALS {
        bigint id PK
        bigint plant_id FK
        bigint material_id FK
        boolean is_enabled
    }
```

`inventory_movements` sólo representa una dependencia futura: no forma parte de
MV-059 ni se deriva ninguna existencia al habilitar un material. AUD-INVENTARIO-01
sustituye la conexión conceptual implícita previa: los movimientos/saldos futuros
pertenecen al Servicio y Material; `plant_materials` permanece como habilitación
local de la Planta.

### Material maestro `materials` implementado en MV-060

| Campo propuesto | Regla de diseño |
| --- | --- |
| `id` | PK técnica `BIGINT UNSIGNED`; no usar el código KP como PK. |
| `code` | Texto oficial obligatorio de máximo 30 caracteres, espacios exteriores recortados, normalizado a mayúsculas, ceros significativos preservados y único globalmente. |
| `name` | Descripción oficial obligatoria; admite repetición. |
| `material_group_id` | FK restrictiva obligatoria a `material_groups`; una alta o reasignación exige grupo activo. |
| `type` | `CHAR(1)` o enum restringido a `N`/`R`; es atributo de identidad, no saldo ni conversión. |
| `unit_id` | FK restrictiva obligatoria a `maintenance_units`; una nueva asignación exige unidad activa. |
| `is_active` | Estado administrativo global, booleano, por defecto activo. |
| Timestamps | `created_at` y `updated_at`, conforme a los catálogos actuales. |

No se propone borrado físico ni `softDeletes`. Una referencia histórica conserva
su material; el código no deberá cambiarse libremente tras ser referenciado por
relaciones o movimientos futuros. La descripción puede cambiar administrativamente
en el catálogo maestro, pero los futuros movimientos deberán guardar los datos
históricos que se aprueben para su reporte.

### Grupos administrables de MV-060

Antes de ejecutar migraciones operativas, la decisión se corrigió: `material_groups`
es un catálogo global con `id`, `name` único, `is_active` y timestamps. El Resource
global de `/admin` permite al Administrador crear, editar y activar/desactivar;
Jefe de supervisores sólo consulta y Supervisor no accede. La instalación inicial
idempotente contiene Durmientes, Riel, Accesorios, Elementos de Herraje y Otros,
sin sobrescribir modificaciones ni borrar grupos adicionales. No hay borrado en
interfaz. El bloqueo Eloquent no cubre Query Builder o SQL directo; la FK
restrictiva protege grupos referenciados y no se agregan triggers.

### Unidades de inventario

`maintenance_units` ya es un catálogo global con identidad técnica, unicidad de
nombre y símbolo, estado activo e histórico preservado. Es reutilizable como
referencia de unidad de inventario; no se justifica crear una segunda tabla de
unidades sólo para materiales.

La fuente de materiales no fue proporcionada en el repositorio y no trae una
unidad por código. MV-060 aprueba y exige una unidad desde el alta: el formulario
preselecciona `Pieza (pza)` si ambas claves coinciden en una unidad activa y
permite elegir otra unidad activa. No se infieren unidades desde la descripción,
no se crean unidades duplicadas y no hay conversiones. La aplicación general de
Pieza, especialmente para balasto, continúa pendiente de confirmación operativa.

### Catálogo de Planta implementado en MV-061: `plant_materials`

| Campo propuesto | Regla de diseño |
| --- | --- |
| `id` | PK técnica, siguiendo los pivotes con identidad del proyecto. |
| `plant_id` | FK restrictiva obligatoria a `plants`. |
| `material_id` | FK restrictiva obligatoria a `materials`. |
| `is_enabled` | Booleano local, por defecto habilitado al agregar. |
| Timestamps | Fecha de primera incorporación y última habilitación/deshabilitación. |

Restricciones implementadas en MV-061:

- índice único `(plant_id, material_id)`;
- FKs restrictivas, sin cascadas de borrado histórico;
- reactivación mediante actualización de la fila existente;
- consulta y escritura de dominio acotadas por Planta y autorizadas en servidor;
- ninguna columna que duplique `code`, `name`, `type`, grupo o unidad del
  material maestro.

No se proponen actor de creación/actualización adicionales: los catálogos actuales
no los almacenan. Si la auditoría por usuario se exige para altas y bajas locales,
deberá aprobarse explícitamente antes de añadir campos. El modelo bloquea el
cambio ordinario de `plant_id`/`material_id` y el borrado Eloquent; las FKs
restrictivas conservan integridad. La interfaz de administración no forma parte
de MV-061 y queda para MV-062.

## Estado global y estado local

`materials.is_active` y `plant_materials.is_enabled` no se sincronizan. Una baja
local no modifica el maestro ni otras Plantas. Una baja global preserva todas las
relaciones y el histórico.

Una baja global bloquea nuevas operaciones ordinarias futuras sin cambiar
automáticamente `plant_materials.is_enabled`, existencias, movimientos o el
histórico. La reactivación global tampoco reactiva una relación local deshabilitada.
Las reglas de regularización y corrección histórica se decidirán en MV-063 a
MV-070.

## Integridad futura de inventario

RN-INV-001 sustituye la propuesta anterior de inventario independiente por
Planta: el mismo `material_id` identifica el catálogo maestro y el saldo futuro
se acota a Servicio–Material, con Planta derivada desde el Servicio. No hay
transferencia automática entre Servicios, incluso dentro de una misma Planta;
`plant_material_id` no será dueño de existencia. La regla de operaciones físicas
en Servicios simultáneos queda pendiente y se documenta en
`auditoria-modelo-inventarios-por-servicio.md`.

Existe una tensión que queda pendiente: RN-013 menciona saldo por
Planta/Material/Condición, mientras que la decisión aprobada establece que `N` y
`R` son materiales distintos. `type = N/R` no debe reutilizarse como condición
mutable ni permitir una conversión automática de un código a otro. MV-063 deberá
definir si existe una dimensión de condición adicional y, de existir, su conjunto
de valores y relación con el saldo, sin alterar esta identidad de material.

## Autorización del maestro global y relación local

| Operación | Permiso existente | Perfiles |
| --- | --- | --- |
| Consultar material maestro | `maintenance.material.view` | Administrador, Jefe y Supervisor dentro de su consulta autorizada. |
| Alta, edición, activación y desactivación global | `maintenance.material.create` / `maintenance.material.update` | Sólo Administrador; Jefe conserva consulta y Supervisor denegado. |
| Agregar, habilitar, deshabilitar o reactivar material de Planta | `maintenance.plant-material.manage` + alcance de actualización de Planta | Administrador y Jefe de supervisores; Supervisor denegado. |
| Movimientos futuros | `maintenance.inventory.move` / `maintenance.inventory.adjust` | Fuera de MV-059; aplicar las Policies y alcance por Planta que se aprueben. |

Los permisos ya existen en el seeder. MV-061 reutiliza `PlantPolicy::manageMaterials`
para combinar ese permiso con el alcance existente de Planta, sin una Policy ni
permiso paralelo. Mientras no exista delegación administrativa por Planta, los
roles administrativos actuales son el único alcance comprobable; no se infiere
autorización granular nueva.

## Fuente oficial e incidencias

No se encontró en el repositorio el archivo fuente del catálogo KP; sólo están los
PDF/XLSX de documentación y planificación. No se afirma una auditoría integral
del catálogo. Antes de importar en una actividad posterior se requiere una copia
trazable de la fuente y un informe de filas rechazadas.

Incidencias comunicadas para revisión humana previa a cualquier importación:

| Código | Referencias incompatibles | Tratamiento propuesto |
| --- | --- | --- |
| KP077 | Riel 80 lbs/yd x 40', R; Injerto de riel, R. | Bloquear ambas filas del lote hasta que K&P determine la identidad/código correcto. |
| KP257 | Balasto tipo basáltico, N; `Crear nuevo producto`, N. | Bloquear el código; confirmar si la segunda fila es un artefacto de interfaz antes de importar. |

No se renumeran, fusionan ni eliminan silenciosamente códigos. Descripciones
iguales con códigos distintos sí se admiten; un mismo código con identidades
distintas no.

## Casos de aceptación del diseño

| Caso | Resultado de diseño | Estado |
| --- | --- | --- |
| Crear KP001 y repetir KP001 | El segundo se rechaza por unicidad global. | Aprobado. |
| KP018 con misma descripción de KP001 | Se admite: ID, código y tipo son independientes. | Aprobado. |
| Agregar KP001 a Planta A y B | Dos relaciones distintas, una por Planta. | Aprobado. |
| Deshabilitar A y mantener B habilitada | Sólo cambia la fila de A. | Aprobado. |
| Reactivar KP001 en A | Actualiza la relación A–KP001 existente; no duplica. | Aprobado. |
| KP018 habilitado y KP001 deshabilitado en A | Estados locales independientes. | Aprobado. |
| Consultar KP072 sin agregarlo | Visible en el maestro, sin relación ni operación en la Planta. | Aprobado. |
| Habilitar o deshabilitar | No crea, borra ni ajusta existencias o movimientos. | Aprobado. |
| Material deshabilitado con saldo | Saldo e histórico se preservan; operación ordinaria nueva se bloquea localmente. | Aprobado. |
| Editar código/descripción desde una Planta | Denegado: son atributos maestros. | Aprobado. |
| Duplicar Planta–Material | Rechazado por `(plant_id, material_id)`. | Aprobado. |
| Baja global de material habilitado | Historial y relación se conservan; efecto operativo exacto pendiente. | Pendiente de aprobación. |
| Material sin unidad oficial | Alta maestra posible según propuesta; habilitación/uso pendiente de aprobación. | Pendiente de aprobación. |
| KP077 o KP257 duplicado | Lote detenido para revisión, sin autocorrección. | Aprobado. |
| Operación de una Planta sobre otra | Debe ser denegada por Policy/scope futuros. | Aprobado como requisito; implementación posterior. |
| Saldos de Servicios distintos | Independientes; se implementan en MV-063+. | Aprobado como requisito; implementación posterior. |

## Dependencias y límites

- MV-060 implementó la administración restringida del material maestro, sin
  importar el lote fuente.
- MV-061 modelará `plant_materials`; MV-062 construirá su habilitación local.
- MV-063 a MV-070 diseñarán e implementarán movimientos, saldos, concurrencia,
  no negativos, ajustes y recobro sin reinterpretar N/R.
- MV-059 no crea pruebas automatizadas de modelos o tablas inexistentes.
