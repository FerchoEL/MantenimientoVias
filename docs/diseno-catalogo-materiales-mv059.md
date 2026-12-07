# MV-059 — Diseño del catálogo global de materiales

Fecha: 2026-12-07. Alcance: análisis y diseño; no se crean tablas, modelos,
formularios, importadores, existencias ni movimientos.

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
    MATERIAL_GROUPS ||--o{ MATERIALS : clasifica
    MAINTENANCE_UNITS ||--o{ MATERIALS : mide_opcionalmente
    PLANT_MATERIALS ||--o{ INVENTORY_MOVEMENTS : futuro

    MATERIALS {
        bigint id PK
        varchar code UK
        varchar name
        bigint material_group_id FK
        char type
        bigint maintenance_unit_id FK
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
MV-059 ni se deriva ninguna existencia al habilitar un material.

### Material maestro futuro: `materials`

| Campo propuesto | Regla de diseño |
| --- | --- |
| `id` | PK técnica `BIGINT UNSIGNED`; no usar el código KP como PK. |
| `code` | Texto oficial, espacios exteriores recortados, ceros significativos preservados, obligatorio y único globalmente. Longitud por confirmar contra el archivo oficial. |
| `name` | Descripción oficial obligatoria; admite repetición. |
| `material_group_id` | Grupo maestro obligatorio; FK restrictiva propuesta a `material_groups`. |
| `type` | `CHAR(1)` o enum restringido a `N`/`R`; es atributo de identidad, no saldo ni conversión. |
| `maintenance_unit_id` | FK restrictiva propuesta a `maintenance_units`; inicialmente nullable mientras no exista unidad oficial confirmada. |
| `is_active` | Estado administrativo global, booleano, por defecto activo. |
| Timestamps | `created_at` y `updated_at`, conforme a los catálogos actuales. |

No se propone borrado físico ni `softDeletes`. Una referencia histórica conserva
su material; el código no deberá cambiarse libremente tras ser referenciado por
relaciones o movimientos futuros. La descripción puede cambiar administrativamente
en el catálogo maestro, pero los futuros movimientos deberán guardar los datos
históricos que se aprueben para su reporte.

### Grupos: alternativa recomendada

Se recomienda `material_groups` como catálogo maestro controlado, con nombre
único y estado activo, en vez de texto libre o un enum de aplicación. Mantiene los
grupos oficiales sin copiar cadenas entre materiales y permite administrar un
grupo futuro sin desplegar código. Su implementación es posterior y deberá
confirmar los nombres y el tratamiento de grupos inactivos; MV-059 no crea la
tabla ni inventa grupos adicionales.

### Unidades de inventario

`maintenance_units` ya es un catálogo global con identidad técnica, unicidad de
nombre y símbolo, estado activo e histórico preservado. Es reutilizable como
referencia de unidad de inventario; no se justifica crear una segunda tabla de
unidades sólo para materiales.

La fuente de materiales no fue proporcionada en el repositorio y no trae una
unidad por código. Por ello, la asignación `materials.maintenance_unit_id` queda
pendiente de validación funcional: se propone permitir el alta maestra sin unidad
para conservar el catálogo oficial, pero bloquear su habilitación o uso operativo
ordinario hasta asignar una unidad activa. Esta propuesta requiere aprobación
antes de MV-060/MV-062; no se infieren piezas, metros, kilogramos ni conversiones.

### Catálogo de Planta futuro: `plant_materials`

| Campo propuesto | Regla de diseño |
| --- | --- |
| `id` | PK técnica, siguiendo los pivotes con identidad del proyecto. |
| `plant_id` | FK restrictiva obligatoria a `plants`. |
| `material_id` | FK restrictiva obligatoria a `materials`. |
| `is_enabled` | Booleano local, por defecto habilitado al agregar. |
| Timestamps | Fecha de primera incorporación y última habilitación/deshabilitación. |

Restricciones necesarias en MV-061:

- índice único `(plant_id, material_id)`;
- FKs restrictivas, sin cascadas de borrado histórico;
- reactivación mediante actualización de la fila existente;
- consulta y escritura acotadas por Planta y autorizadas en servidor;
- ninguna columna que duplique `code`, `name`, `type`, grupo o unidad del
  material maestro.

No se proponen actor de creación/actualización adicionales: los catálogos actuales
no los almacenan. Si la auditoría por usuario se exige para altas y bajas locales,
deberá aprobarse explícitamente antes de añadir campos.

## Estado global y estado local

`materials.is_active` y `plant_materials.is_enabled` no se sincronizan. Una baja
local no modifica el maestro ni otras Plantas. Una baja global preserva todas las
relaciones y el histórico.

El efecto exacto de una baja global sobre una relación local previamente habilitada
no está aprobado. Propuesta conservadora para aprobación: impedir nuevas
incorporaciones, reactivaciones y operaciones ordinarias de ese código sin cambiar
automáticamente `plant_materials.is_enabled`; las regularizaciones y correcciones
históricas se decidirán en MV-063 a MV-070. Ninguna interfaz debe implementar esta
propuesta hasta su aprobación.

## Integridad futura de inventario

El inventario será independiente por Planta. El mismo `material_id` en Planta A y
Planta B identifica el mismo catálogo maestro, pero no comparte saldos ni
movimientos. La futura existencia deberá estar acotada al `plant_material_id` o a
la combinación Planta–Material equivalente validada bajo transacción.

Existe una tensión que queda pendiente: RN-013 menciona saldo por
Planta/Material/Condición, mientras que la decisión aprobada establece que `N` y
`R` son materiales distintos. `type = N/R` no debe reutilizarse como condición
mutable ni permitir una conversión automática de un código a otro. MV-063 deberá
definir si existe una dimensión de condición adicional y, de existir, su conjunto
de valores y relación con el saldo, sin alterar esta identidad de material.

## Autorización propuesta para implementación posterior

| Operación futura | Permiso existente | Propuesta de perfiles |
| --- | --- | --- |
| Consultar material maestro | `maintenance.material.view` | Administrador, Jefe y Supervisor dentro de su consulta autorizada. |
| Alta, edición y baja global | `maintenance.material.create` / `maintenance.material.update` | Administrador y Jefe de supervisores; Supervisor denegado. |
| Agregar, habilitar, deshabilitar o reactivar material de Planta | `maintenance.plant-material.manage` | Administrador y Jefe de supervisores; Supervisor denegado. |
| Movimientos futuros | `maintenance.inventory.move` / `maintenance.inventory.adjust` | Fuera de MV-059; aplicar las Policies y alcance por Planta que se aprueben. |

Los permisos ya existen en el seeder, pero no hay modelos, Policies ni un modelo
de delegación administrativa por Planta. Mientras esa delegación no exista, los
roles administrativos actuales son el único alcance comprobable; no se infiere una
autorización granular nueva para una Planta concreta.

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
| Saldos de Planta A y B | Independientes; se implementan en MV-063+. | Aprobado como requisito; implementación posterior. |

## Dependencias y límites

- MV-060 implementará la administración restringida del material maestro, una vez
  resueltas unidades y validación del lote fuente.
- MV-061 modelará `plant_materials`; MV-062 construirá su habilitación local.
- MV-063 a MV-070 diseñarán e implementarán movimientos, saldos, concurrencia,
  no negativos, ajustes y recobro sin reinterpretar N/R.
- MV-059 no crea pruebas automatizadas de modelos o tablas inexistentes.
