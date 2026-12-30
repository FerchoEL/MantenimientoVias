# Estado del proyecto

**Actualización documental comprobada:** 2026-10-26. La integración no implementa funcionalidades ni revalida la base de datos. Los datos históricos se distinguen a continuación.

Referencias: [AGENTS.md](../AGENTS.md), [PLANS.md](../PLANS.md), [dominio](../.ai/rules/kpgroup-domain.md) y [decisiones](decisiones-tecnicas.md).

## Entorno previamente reportado (verificar en servidor)
- Ruta: `/var/www/html/mantenimiento-vias`; BD `kp_mantenimiento_vias`.
- Laravel 13.38.0, PHP 8.3.30, Filament 5.10.3, MariaDB 10.11.14, Spatie Permission instalado; autenticación del panel `/admin` reportada.
- `RolePermissionSeeder` reportado ejecutado; roles: Administrador, Jefe de supervisores y Supervisor. No asumir que todas las policies o migraciones estén listas.

## Estado del Gantt (referencia del archivo, no validación Git)
- MV-001 y MV-002: Completada; MV-003: En proceso; MV-004 y MV-005: Completada.
- MV-006, MV-007, MV-008: Por iniciar según corte de hoja `GANTT ACTIVIDADES`.
- Contexto documental integrado con autorización. Boost se instaló posteriormente con autorización separada (ver sección final). MV-006…008 sigue sin implementarse por estas tareas; no se cambian estados funcionales.

## Comprobaciones obligatorias Codex
- `git status --short`, branch/HEAD, `composer show`, Artisan, esquema migrations y archivos existentes.
- Determinar si ya existe `AGENTS.md`, MCP, Boost, documentación o desarrollos Client/Plant. No sobrescribir ni reinstalar duplicados.
- Diferenciar `reportado`, `comprobado`, `pendiente`, `bloqueado`. No marcar terminado sin evidencia.

## Bitácora de cambios (completar al operar en repositorio)
| Fecha | Tarea | Archivos/commit | Pruebas y resultados | Estado | Riesgos/bloqueos |
|---|---|---|---|---|---|
| 2026-10-26 | Paquete de contexto generado fuera del servidor | Pendiente de integrar | Sin ejecución en repositorio | Propuesto | Codex debe auditar conflictos |

## Integración documental comprobada — 2026-10-26

- AGENTS.md sustituye el bootstrap por instrucciones unificadas; las reglas de
  dominio están en .ai/rules/kpgroup-domain.md. AGENTS_KPGroup_Fusionado.md remite
  a estos archivos para evitar instrucciones duplicadas.
- PLANS.md, los documentos de docs/ y las guías de contexto/importación enlazan
  las instrucciones vigentes; ambos short_name figuran opcionales.
- El responsable confirmó unicidad de planta por cliente, desactivación sin
  cascada y bloqueo de nuevas operaciones, conservando histórico. La clasificación
  detallada de operaciones y otras preguntas permanece en decisiones-tecnicas.md.
- Rama comprobada: main; HEAD: 1add16f. Los documentos del paquete ya aparecían
  sin seguimiento antes de esta integración; no se crea commit ni se añaden al índice.
- Boost no figuraba instalado en la revisión previa; esta integración no lo instala
  ni configura MCP. No se ejecutan migraciones ni pruebas funcionales.
- Validación documental ejecutada: 13 Markdown revisados, 75 enlaces locales
  válidos y ambos short_name nullable consistentes. Los 128 identificadores
  MV-001…MV-128 siguen consecutivos y sin cambios en el índice Gantt.
- Comparación SHA-256: 44 archivos de código, dependencias, fuentes originales
  e índice Gantt sin cambios frente al inicio. git diff --check sin errores.
- Fuentes PDF/XLSX: presencia comprobada; contenido no releído en esta integración.

| Fecha | Tarea | Archivos/commit | Validación | Estado | Pendientes |
|---|---|---|---|---|---|
| 2026-10-26 | Integración documental autorizada | AGENTS.md, .ai/rules/kpgroup-domain.md, PLANS.md, guías de raíz y seis Markdown de docs/; sin commit | Revisión documental; sin ejecución funcional | Integrado documentalmente | Boost, implementación funcional y preguntas abiertas requieren trabajo separado |

## Laravel Boost y MCP — comprobación del 2026-10-26

Instalación autorizada por el responsable en esta conversación, posterior a la
integración documental. No se ejecutaron migraciones, seeders, commits ni push.
No se implementaron MV-006…MV-008 ni se modificó lógica funcional.

### Versiones y compatibilidad verificadas

- PHP 8.3.30; Composer 2.10.3; Codex CLI 0.162.0-alpha.17.2.
- Laravel Boost v2.10.3, dependencia de desarrollo `^2.10`.
- Boost requiere PHP ^8.2 y admite Illuminate ^13.0; el entorno cumple.
  `composer check-platform-reqs` pasó después de instalar.
- Se añadieron cinco paquetes: laravel/boost v2.10.3, laravel/mcp v1.1.2,
  laravel/roster v1.0.0, composer/semver 3.5.2 y symfony/yaml v7.4.21.
- Comparación de composer.lock: cero actualizaciones y cero eliminaciones de
  paquetes existentes. Laravel 13.38.0, Filament 5.10.3 y Spatie Permission 8.3.2
  se conservaron. Composer no reportó avisos de vulnerabilidad en esta ejecución.
- Los scripts existentes de Composer ejecutaron package:discover,
  filament:upgrade y vendor:publish de laravel-assets. Se republicaron assets
  de Filament y limpiaron cachés de configuración, rutas y vistas; no se cambió
  la versión de Filament. No se ejecutó el script setup ni migraciones.

### Configuración creada y conservación de instrucciones

- [boost.json](../boost.json): Codex, directrices, MCP y seis habilidades:
  infer-conventions, laravel-best-practices, testing-best-practices,
  tailwindcss-development, filament-development y laravel-permission-development.
  Archivos en `.agents/skills/` (35 Markdown, seis SKILL.md y sus referencias).
- `.codex/config.toml`: servidor laravel-boost STDIO mediante php artisan boost:mcp,
  directorio `/var/www/html/mantenimiento-vias`, timeout de inicio 30 s y de herramientas 120 s.
  La configuración es local y ya estaba excluida por `.gitignore`; no se cambió
  esa exclusión ni se añadió un servidor global duplicado.
- CACHE_STORE=array y BOOST_PHP_EXECUTABLE_PATH="env CACHE_STORE=array php" en el
  entorno MCP mantienen caché en memoria tanto en servidor como en herramientas
  aisladas. Este ajuste es necesario porque DatabaseSchema usa Cache::remember
  y ToolExecutor limpia variables cargadas desde .env en sus subprocesos.
  No se cambió .env ni la configuración de caché de la aplicación web.
- [AGENTS.md](../AGENTS.md): un bloque gestionado Boost, texto original KP Group
  conservado íntegro como prefijo y aclaración de integración fuera del bloque.
- [.ai/rules/index.md](../.ai/rules/index.md): índice requerido por las directrices
  nuevas; enlaza kpgroup-domain.md, sin modificar ese archivo de dominio.
- Respaldo local temporal: `/tmp/kpgroup-pre-boost-nyjfth7v/` contiene AGENTS.md,
  composer.json, composer.lock, reglas de dominio y huellas previas. /tmp no es
  almacenamiento permanente. No se creó un commit de respaldo.

### Validación real

`codex mcp list --json` reconoce laravel-boost habilitado y la configuración local.
Un cliente temporal de verificación leyó esa configuración e inició el servidor
con sus argumentos y entorno: initialize, notifications/initialized y tools/list
funcionaron. Las siguientes llamadas tools/call devolvieron isError=false:

| Herramienta | Resultado comprobado |
|---|---|
| application-info | PHP, Laravel, motor MariaDB y versiones de paquetes |
| database-connections | Conexión predeterminada mariadb y nombres de conexiones; sin credenciales |
| database-schema | Esquema resumido de 14 tablas; no existen clients ni plants |
| database-query | SELECT DATABASE(), VERSION(): kp_mantenimiento_vias, MariaDB 10.11.14 |
| search-docs | Resultados reales filtrados por laravel/framework@13.x y filament/filament@5.x |

La consulta database-query se ejecuta en transacción READ ONLY con rollback según
la implementación instalada. El esquema solo consulta metadatos y usa caché en
memoria. No se invocaron herramientas de escritura.

El servidor anunció diez herramientas: las cinco anteriores y browser-logs,
get-absolute-url, last-error, read-log-entries y record-rule. Estas últimas cinco
no se ejecutaron; record-rule escribe archivos y no se usó. Tinker no está
expuesto con la configuración predeterminada de esta versión.

Modelos: `php artisan model:show 'App\Models\User' --json --no-interaction`
comprobó atributos, casts y relaciones de User mediante metadatos, sin consultar
registros personales. Esta fue una comprobación por Artisan, no por MCP:
application-info de Boost 2.10.3 no devuelve la lista de modelos Eloquent.

### Integridad, límites y próximos pasos

- El texto previo de AGENTS.md se comparó con el respaldo y permanece íntegro fuera
  del bloque gestionado. Las reglas de dominio, fuentes originales y Gantt no cambiaron.
- Comparación SHA-256 frente al inicio: sin cambios en app/, config/, database/,
  routes/, resources/ y tests/, ni en documentos previos distintos de AGENTS.md
  y este registro. composer.lock solo añade los cinco paquetes indicados.
- `git diff --check`: sin errores. No se ejecutó la suite funcional; la verificación
  fue de instalación, configuración, protocolo MCP y consultas de lectura.
- El sandbox bloqueó inicialmente las escrituras en .agents/.codex y el acceso
  de red; la instalación se completó con permisos ampliados autorizados.
- La sesión de chat activa no incorporó dinámicamente las herramientas Boost.
  La comunicación del servidor se comprobó con un cliente de protocolo independiente,
  no mediante una nueva sesión del agente. Reiniciar la extensión o abrir una sesión
  nueva y comprobar `/mcp` para confirmar su disponibilidad en la interfaz.
- Antes de MV-006…MV-008: asignar explícitamente ese bloque, leer decisiones y modelo,
  resolver colación/unicidad y clasificación de operaciones bajo cliente inactivo,
  confirmar BD de pruebas aislada y planear pruebas de ambos short_name opcionales,
  relaciones, unicidad por cliente e histórico. No incluir Resources MV-009/MV-010.

Fuentes oficiales consultadas: [Laravel Boost](https://laravel.com/framework/docs/boost)
y [MCP para Codex](https://learn.chatgpt.com/docs/extend/mcp?surface=cli).

## MV-006…MV-008 — resultados comprobados el 2026-10-26

Esta sección posterior actualiza el estado histórico anterior. Alcance autorizado
por la solicitud adjunta «KP Group — Implementación MV-006 a MV-008».
Inicio: rama main, HEAD 24d53e5 (chore: configurar Laravel Boost 2.10.3 para Codex),
árbol limpio. No se crearon commits ni se hizo push durante este bloque.

| Actividad | Estado del bloque | Evidencia y límite |
|---|---|---|
| MV-006 | Completada: diseño del alcance solicitado documentado | Sección 7 del PDF contrastada; modelo-datos.md y decisiones-tecnicas.md recogen estructura, aclaraciones y límites. Colación/concurrencia requieren validación posterior. |
| MV-007 | Parcial | Dos migraciones creadas, ejecutadas y comprobadas en SQLite :memory:, incluyendo down/up. NO ejecutadas ni validadas en MariaDB de desarrollo o testing. |
| MV-008 | Completada en el alcance Eloquent probado en SQLite | Modelos, relaciones, factories y bloqueo de altas probados. No incluye Resources, Policies, autorización HTTP ni otros módulos. |

### Archivos de implementación

- app/Models/Client.php y app/Models/Plant.php.
- database/factories/ClientFactory.php y database/factories/PlantFactory.php.
- database/migrations/2026_10_27_021628_create_clients_table.php.
- database/migrations/2026_10_27_021629_create_plants_table.php.
- tests/DatabaseTestCase.php.
- tests/Feature/Models/ClientTest.php y tests/Feature/Models/PlantTest.php.
- tests/Feature/Database/ClientPlantMigrationsTest.php.
- Documentación actualizada: modelo-datos.md, decisiones-tecnicas.md y este archivo.

Los nombres de migración fueron generados por Artisan con el reloj UTC del
servidor; no modifican fechas ni identificadores del Gantt.

### Verificaciones ejecutadas

- Versiones instaladas: Laravel 13.38.0, Filament 5.10.3, Spatie Permission 8.3.2.
- route:list --path=admin: dashboard, login y logout registrados. User sigue sin
  FilamentUser/canAccessPanel; no se tocó MV-003 ni se probó login HTTP.
- Boost no aparece como herramienta nativa en esta sesión. Se invocó su herramienta
  SearchDocs mediante boost:execute-tool: documentación Laravel 13 sobre eventos
  Eloquent y migraciones. DatabaseSchema, con CACHE_STORE=array, confirmó esquema
  previo MariaDB de 14 tablas, sin clients/plants; solo lectura de metadatos.
- Suite del bloque: **15 pruebas, 45 aserciones, todas pasaron**.
- Suite completa: **17 pruebas, 47 aserciones, todas pasaron** (incluye las dos
  pruebas de ejemplo previas). No confundirlas con pruebas de autenticación.
- Cobertura: relación 1:N y belongsTo, exclusión de plantas de otro cliente,
  ambos short_name nulos/asignables, observations nullable, defaults y casts,
  unicidad dentro del cliente, duplicidad entre clientes, FK inexistente/omitida,
  eliminación restringida, desactivación sin cascada, datos previos consultables,
  altas bloqueadas por create/save/relación y rechazo con estado del cliente
  desactualizado en memoria. Reversión y reaplicación de las nuevas migraciones.
- Base efectiva: testing / sqlite / :memory:, PDO sqlite, archivo vacío en
  PRAGMA database_list y foreign_keys=1. DatabaseTestCase valida configuración al
  arrancar y conexión efectiva antes de que LazilyRefreshDatabase migre.
- Prueba negativa deliberada: ejecutar un caso con DB_CONNECTION=mariadb y
  DB_DATABASE=kp_mantenimiento_vias produjo RuntimeException de la barrera antes
  de consultar/migrar. Salida 2 esperada, cero aserciones; no es fallo funcional.
- Pint --dirty --format agent aplicado; git diff --check sin errores.
- No se ejecutaron migraciones ni seeders en MariaDB. Sin cambios en User,
  proveedores del panel, permisos, migraciones previas, fuentes originales o Gantt.

### Comandos de validación y aplicación posterior

Pruebas aisladas (ejecutado; no utiliza MariaDB):

```bash
APP_ENV=testing APP_CONFIG_CACHE=/tmp/kpgroup-mv006-no-config-cache.php DB_CONNECTION=sqlite DB_DATABASE=:memory: DB_URL= DB_FOREIGN_KEYS=true CACHE_STORE=array SESSION_DRIVER=array vendor/bin/phpunit --do-not-cache-result
```

Antes de reutilizar el comando, comprobar que la ruta APP_CONFIG_CACHE no contiene
un caché de configuración. La barrera de DatabaseTestCase rechaza destinos no aislados.

**Solo tras autorización para la base de destino y comprobar su conexión efectiva**,
revisar primero el estado, después el SQL y finalmente aplicar exclusivamente
estas dos migraciones (comandos propuestos, NO ejecutados en MariaDB):

```bash
php artisan migrate:status --database=mariadb
php artisan migrate --database=mariadb --path=database/migrations/2026_10_27_021628_create_clients_table.php --path=database/migrations/2026_10_27_021629_create_plants_table.php --pretend --no-interaction
php artisan migrate --database=mariadb --path=database/migrations/2026_10_27_021628_create_clients_table.php --path=database/migrations/2026_10_27_021629_create_plants_table.php --no-interaction
php artisan migrate:status --database=mariadb
```

Validar antes en una MariaDB exclusiva de testing, con conexión separada y sin
reutilizar kp_mantenimiento_vias. La suite actual está intencionalmente limitada a
SQLite; una prueba MariaDB necesitará su configuración y protección específicas.
Validaciones pendientes allí: tipos unsigned, longitudes varchar en modo estricto,
colación/caso/acentos/espacios, FK/índice y concurrencia real. SQLite no acredita
esas propiedades de MariaDB. down() elimina las tablas y sus datos: no usarlo
como reversión inocua después de capturar información real.

### Límites y pendientes

- El callback creating valida altas Eloquent; SQL directo, insert/upsert y
  saveQuietly/withoutEvents lo omiten. No es una restricción de base de datos.
- La comprobación de activo y el INSERT no son atómicos frente a una desactivación
  concurrente. Coordinar transacciones/bloqueos en futuros escritores si se requiere
  esa garantía; no se declara probada concurrencia con SQLite.
- Histórico comprobado en este bloque: clientes, plantas, atributos y relaciones
  existentes conservados al desactivar. No existen aún históricos operativos de
  servicios/reportes ni se implementó autorización para su lectura.
- Pendientes de definición: colación y tratamiento de correcciones/reasignación,
  reactivación y otras operaciones bajo cliente inactivo. El alta de nuevas plantas
  ya está definida y cubierta; no bloquear por ello el resto del diseño aprobado.
- MV-009/MV-010, Resources, vías, cambios y tramos no se implementaron.
- Propuesta de commit (no creado): `feat: implementar clientes y plantas MV-006 a MV-008`.

Bloque detenido para revisión antes de continuar con el siguiente alcance.

## MV-003 — acceso al panel verificado el 2026-10-27

Autorización: solicitud completa «KP Group — Desarrollo MV-003, MV-009 y MV-010».
Fuentes revisadas: AGENTS.md, PLANS.md, reglas de dominio, arquitectura, modelo de
datos, reglas de negocio, decisiones y estado; documentación funcional v1.1,
especialmente secciones 2, 6, 7, 8, 9, 14, 16 y 17. Boost MCP disponible: inspección
de aplicación, consultas SELECT y search-docs para Filament 5.

### Estado real y cambios de esta etapa

- Antes de esta etapa, User tenía HasRoles, pero no FilamentUser/canAccessPanel.
  El middleware instalado permitía usuarios autenticados sin ese contrato en local
  y los rechazaba fuera de local. No había pruebas de autenticación del panel.
- app/Models/User.php ahora implementa FilamentUser y limita el panel admin a los
  tres roles aprobados, comprobando el guard del panel. Sin dependencia de APP_ENV.
- Creado tests/Feature/AdminPanelAuthenticationTest.php. AdminPanelProvider y
  RolePermissionSeeder no se modificaron; no se añadieron permisos persistidos.
- Login, dashboard y logout mantienen sus rutas Filament existentes.
- Git conserva los cambios previos de MV-006…008. No se modificaron sus migraciones,
  modelos ni factories, fuentes originales, Gantt, dependencias o .env.

Actualización de evidencia MariaDB frente al apartado histórico anterior: las
consultas de solo lectura confirman que clients y plants ya existen y que ambas
migraciones 2026_10_27_021628/021629 están registradas en el lote 3. No fueron
ejecutadas por esta etapa. Esta evidencia no equivale a una suite MariaDB aprobada;
las pruebas específicas de colación, límites y concurrencia continúan pendientes.

### Pruebas ejecutadas

- Primera ejecución de la nueva clase: 23 pruebas, 80 aserciones, todas aprobadas.
- Tras añadir el caso de guard distinto, suite completa: **41 pruebas y 128
  aserciones, todas aprobadas**. Incluye 24 pruebas nuevas de MV-003 y las 17 previas.
- Cobertura nueva: login para los tres roles; credenciales incorrectas; denegación
  de login y acceso directo sin rol o con rol externo en local/production; acceso
  permitido en ambos entornos; visitante redirigido; logout e invalidación de sesión;
  retirada de rol durante sesión; permiso core.view insuficiente por sí solo;
  rechazo de otro panel y de rol con guard diferente.
- Se ejercitaron rutas HTTP y el componente Livewire real de login. No se realizó
  validación visual en navegador ni login con usuarios reales de MariaDB.
- DatabaseTestCase comprobó testing/sqlite/:memory:, URL vacía y claves foráneas;
  antes de migrar verificó PDO sqlite, archivo vacío y PRAGMA foreign_keys=1.
  Las variantes local/production cambian config(app.env) después de preparar los
  datos aislados, sin cambiar la conexión ni ejecutar pruebas en esos entornos reales.
- Roles y permisos usados como fixtures solo se crearon en SQLite en memoria.
  No se ejecutó RolePermissionSeeder ni ninguna migración en MariaDB.
- Pint --dirty --format agent ejecutado; git diff --check sin errores.

Comando de suite completa ejecutado, tras comprobar inexistente la ruta de caché:

```bash
APP_ENV=testing APP_CONFIG_CACHE=/tmp/kpgroup-mv003-no-config-cache.php DB_CONNECTION=sqlite DB_DATABASE=:memory: DB_URL= DB_FOREIGN_KEYS=true CACHE_STORE=array SESSION_DRIVER=array vendor/bin/phpunit --do-not-cache-result
```

### Estado por etapa y siguiente decisión

| Actividad | Estado comprobado | Límite |
|---|---|---|
| MV-003 | Terminado verificado para autenticación y acceso al panel solicitado | No acredita autorización de operaciones de catálogos todavía inexistentes ni alcance por servicios asignados. |
| MV-009 | Implementada y verificada en SQLite aislada | ClientResource, ClientPolicy, acciones y pruebas; MariaDB pendiente. |
| MV-010 | Implementada y verificada en SQLite aislada | PlantResource, PlantPolicy, acciones y pruebas; MariaDB pendiente. |

La [propuesta mínima de cuatro permisos](decisiones-tecnicas.md#mv-003-y-propuesta-de-permisos-mv-009mv-010--2026-10-27)
está documentada y NO aplicada: view/manage por catálogo, Administrador y Jefe;
sin acceso global para Supervisor ni permisos de eliminación. La sección 6 de la
solicitud requiere autorización expresa antes de modificar seeder o permisos.

Archivos de esta etapa: app/Models/User.php, tests/Feature/AdminPanelAuthenticationTest.php,
docs/decisiones-tecnicas.md y este archivo. Sin commits ni push.
Mensaje de commit propuesto: `feat: validar acceso al panel administrativo MV-003`.

## MV-009/MV-010 — implementación verificada en SQLite el 2026-10-27

Autorización: aprobación expresa de `maintenance.client.view`,
`maintenance.client.manage`, `maintenance.plant.view` y
`maintenance.plant.manage`, exclusivamente para Administrador y Jefe de
supervisores.

- RolePermissionSeeder conserva los 25 permisos previos y agrega únicamente los
  cuatro aprobados. Administrador y Jefe reciben 29; Supervisor conserva 15 y no
  recibe permisos de clientes/plantas. `findOrCreate` y `syncPermissions` mantienen
  la ejecución idempotente. El seeder no se ejecutó en MariaDB.
- Creadas `app/Policies/ClientPolicy.php` y `app/Policies/PlantPolicy.php`.
  Consulta usa `*.view`; creación, edición y activación/desactivación usan
  `*.manage`; `delete`, `deleteAny`, `restore` y `forceDelete` están denegados.
- Creados `ClientResource` y `PlantResource` en `Configuración`, con acciones de
  creación/edición y acción explícita de activar/desactivar. No hay acciones de
  eliminación física ni bulk delete.
- ClientResource valida name requerido/150 y short_name opcional/80, busca ambos
  campos y muestra estado activo. PlantResource muestra cliente, busca por nombre,
  filtra por cliente, valida los límites y unicidad compuesta mediante una regla
  `unique` condicionada por `client_id`; el índice de base de datos sigue siendo
  la garantía final.
- Plant mantiene el bloqueo de alta para cliente inactivo y ahora rechaza también
  la reasignación de una planta hacia un cliente inactivo. No impone restricciones
  adicionales a otros cambios.
- La baja lógica conserva plantas e histórico; no se añadió cascada ni borrado.

### Pruebas de esta etapa

- Suite completa aislada: **47 pruebas y 182 aserciones, todas aprobadas**.
- Incluye la matriz de roles y permisos, idempotencia del seeder, Policies, acceso
  directo por URL para Supervisor, navegación del Resource, ausencia de borrado,
  creación y edición mediante acciones Filament de Clientes y Plantas, unicidad y
  bloqueo de clientes inactivos, reasignación rechazada y conservación histórica.
- La conexión efectiva fue SQLite `:memory:` con foreign keys activadas, validada por
  `DatabaseTestCase` antes de migrar. No se modificó ni reconstruyó
  `kp_mantenimiento_vias`; no se ejecutaron migraciones ni seeders en MariaDB.
- `vendor/bin/pint --dirty --format agent` ejecutado y `git diff --check` limpio.

Estado: MV-009 y MV-010 **implementadas y verificadas en SQLite aislada**. La
validación específica de MariaDB 10.11, incluida su colación efectiva y pruebas de
concurrencia, permanece pendiente. El acceso futuro del Supervisor por servicios
asignados no se implementa porque ese módulo aún no existe.

Archivos de esta etapa: `database/seeders/RolePermissionSeeder.php`,
`app/Policies/ClientPolicy.php`, `app/Policies/PlantPolicy.php`,
`app/Models/Plant.php`, los Resources y sus páginas bajo
`app/Filament/Resources/Clients` y `app/Filament/Resources/Plants`, y
`tests/Feature/CatalogAuthorizationAndResourcesTest.php`.

Comandos propuestos para aplicar después en MariaDB, **no ejecutados**:

```bash
php artisan migrate:status --database=mariadb
php artisan db:seed --class=Database\\Seeders\\RolePermissionSeeder --no-interaction
```

Ejecutar el seeder solo después de verificar la base y autorización de escritura;
la operación es idempotente, pero `syncPermissions` define exactamente los permisos
de los tres roles y debe revisarse frente a permisos añadidos fuera del seeder.

Mensaje de commit propuesto: `feat: implementar autorización y catálogos MV-009 MV-010`.

## Ajustes finales MV-009/MV-010 — verificados el 2026-10-27

- [PlantResource](../app/Filament/Resources/Plants/PlantResource.php) muestra solo
  clientes activos en el selector de creación. Al editar, mantiene disponible el
  cliente actual incluso si está inactivo, preservando la relación histórica.
- Al editar una planta con cliente inactivo se muestra el aviso informativo aprobado;
  es no bloqueante y no cambia las Policies ni crea un mecanismo de congelamiento.
- [config/app.php](../config/app.php) fija `es` como idioma, `es` como fallback y
  `es_MX` para Faker. Los labels de recursos son Cliente/Clientes y Planta/Plantas;
  acciones nativas como Crear, Crear y crear otro, Editar, Guardar cambios y
  Cancelar se resuelven mediante traducciones nativas de Filament 5.
- No se modificaron migraciones, permisos, roles, datos MariaDB ni archivos de
  `vendor`. No se ejecutaron migraciones ni seeders.

Pruebas después de los ajustes: **48 pruebas y 191 aserciones, todas aprobadas** en
SQLite `:memory:` con la conexión efectiva validada por `DatabaseTestCase`. Incluyen
selector de clientes inactivos, edición histórica, aviso no bloqueante, matriz de
permisos, acceso directo, unicidad, baja lógica y ausencia de eliminación física.
`vendor/bin/pint --dirty --format agent` y `git diff --check` terminaron correctamente.

Estado: MV-009 y MV-010 quedan **terminadas y verificadas en SQLite aislada**. Sigue
pendiente la comprobación visual en navegador y la validación específica de MariaDB
10.11; ninguna de las dos se ejecutó en esta etapa.

Archivos modificados en este ajuste: `app/Filament/Resources/Plants/PlantResource.php`,
`config/app.php`, `tests/Feature/CatalogAuthorizationAndResourcesTest.php`,
`docs/decisiones-tecnicas.md` y este archivo.

Mensaje de commit propuesto: `fix: ajustar idioma y selector histórico de catálogos`.

## MV-011/MV-012 — vías y cambios, verificado en SQLite el 2026-10-29

Autorización: solicitud adjunta «KP GROUP — SEMANA 02 — MV-011 y MV-012».
Fuentes contrastadas: AGENTS.md, PLANS.md, reglas de dominio, arquitectura,
modelo-datos, reglas de negocio, decisiones, estado y Documentación Funcional y
Técnica v1.1 (secciones 3, 4/RN-005 y RN-026, 6/RF-003 a RF-005, 7, 8 y 9).
Versiones comprobadas: PHP 8.3.30, Laravel 13.38.0, Filament 5.10.3, Spatie
Permission 8.3.2, Laravel Boost 2.10.3 y MariaDB 10.11.14.

### Resultado

- MV-011: diseño documentado; `Track` y `TrackSwitch` son entidades hermanas con
  pertenencia directa a Plant. Por aclaración aprobada el 2026-10-29, Vía es única
  por `(plant_id, name)` y Cambio por `(plant_id, code)`. `TrackSwitch` no es hijo
  de Track; Tramos se implementan en MV-013/MV-014.
- MV-012: dos migraciones, modelos, relaciones tipadas, factories y pruebas
  creados. Las claves foráneas a Plant restringen el borrado; `active` tiene
  default true; campos opcionales admiten NULL. Sin SoftDeletes ni croquis cargados.
- Las altas Eloquent de vías/cambios rechazan cliente o planta inactivos. Desactivar
  cliente o planta no cambia el estado de vías/cambios ni modifica códigos.
- No se modificaron permisos, Resources, migraciones de clientes/plantas, Gantt,
  fuentes, `.env` ni datos MariaDB; no se creó commit.

### Archivos de esta etapa

- Nuevos: `app/Models/Track.php`, `app/Models/TrackSwitch.php`, factories
  correspondientes, migraciones `2026_10_29_212111_create_tracks_table.php` y
  `2026_10_29_212112_create_track_switches_table.php`, pruebas de modelos y
  `tests/Feature/Database/TrackMigrationsTest.php`.
- Modificados: `app/Models/Plant.php`, `docs/modelo-datos.md`,
  `docs/decisiones-tecnicas.md` y este estado.

### Pruebas y límites

- Suite completa aislada: **62 pruebas y 228 aserciones, todas aprobadas**.
  Las tres clases nuevas aportan 14 pruebas y 37 aserciones; cubren relaciones,
  campos nulos, defaults, FK obligatoria/existente, ausencia de unicidad,
  independencia Track/TrackSwitch, conservación al desactivar, restricción de
  borrado de Plant y rollback/reaplicación de las dos migraciones.
- `DatabaseTestCase` comprobó `testing` + SQLite `:memory:`, URL vacía y
  `foreign_keys=1` sobre la conexión efectiva antes de migrar.
- `vendor/bin/pint --format agent` aplicado a archivos PHP nuevos/modificados;
  `vendor/bin/pint --dirty --format agent` pasó.
- Boost confirmó por lectura MariaDB 10.11.14 y ausencia de las tablas nuevas.
  Las migraciones **no se aplicaron ni se probaron en MariaDB**.
- Validación MariaDB pendiente: tipos unsigned, longitudes y nulabilidad
  efectivas, índices/FKs y comportamiento de colación del motor. No se afirma
  validación MariaDB a partir de SQLite.

Comando aislado de suite completa ejecutado (se comprobó que no existiera el
archivo de caché de configuración indicado):

```bash
APP_ENV=testing APP_CONFIG_CACHE=/tmp/kpgroup-mv011-no-config-cache.php DB_CONNECTION=sqlite DB_DATABASE=:memory: DB_URL= DB_FOREIGN_KEYS=true CACHE_STORE=array SESSION_DRIVER=array vendor/bin/phpunit --do-not-cache-result
```

### Comandos propuestos para MariaDB, requieren autorización posterior

No ejecutar hasta confirmar que `mariadb` apunta al destino autorizado y revisar
el SQL de `--pretend`. La migración añade tablas vacías; no modifica tablas
anteriores.

```bash
php artisan migrate:status --database=mariadb
php artisan migrate --database=mariadb --path=database/migrations/2026_10_29_212111_create_tracks_table.php --path=database/migrations/2026_10_29_212112_create_track_switches_table.php --pretend --no-interaction
php artisan migrate --database=mariadb --path=database/migrations/2026_10_29_212111_create_tracks_table.php --path=database/migrations/2026_10_29_212112_create_track_switches_table.php --no-interaction
php artisan migrate:status --database=mariadb
```

Estado: MV-011 y MV-012 implementadas y verificadas en SQLite aislada; MV-012
no queda validada completamente hasta revisión/aplicación en MariaDB autorizada.
Mensaje de commit propuesto: `feat: implementar vias y cambios MV-011 MV-012`.
El bloque se detiene aquí; no se inició MV-013.

## MV-011 a MV-014 — snapshot previo a corrección — 2026-10-29

Autorización: solicitud adjunta «KP GROUP — SEMANA 02 — Ajustes MV-011/MV-012 e
implementación MV-013/MV-014». Se volvieron a contrastar las reglas, arquitectura,
modelo de datos, decisiones, estado y la Documentación Funcional y Técnica v1.1,
secciones 3, 4, 6–9. Boost comprobó por lectura que las migraciones de vías/cambios
no aparecen en `migrations` y que las tablas aún no existen en MariaDB 10.11.14;
por ello sus migraciones no ejecutadas se actualizaron en sitio, según el alcance.

### Resultado

- MV-011/MV-012 actualizadas: `UNIQUE(plant_id, name)` para vías y
  `UNIQUE(plant_id, code)` para cambios. Se preservan FK restrictivas, campos y
  relaciones previas. Alta Eloquent rechaza cliente o planta inactivos.
- MV-013/MV-014 implementadas: tabla y modelo `TrackSection`, factory, relación
  vía-tramos, referencias inicial/final opcionales, unicidad `(track_id, name)` y
  FKs restrictivas a Track y TrackSwitch.
- Inicio y fin se validan por separado al crear y guardar: cada cambio debe estar
  en la planta de la vía actual del tramo, incluso al cambiar `track_id`. El
  nombre manual se conserva literalmente; no se deriva de los cambios.
- Las altas nuevas de tramo requieren cliente, planta y vía activos. Desactivar
  esos catálogos no desactiva ni elimina sus registros relacionados. No se
  bloquearon ediciones generales ni se añadieron UI, Policies, permisos o
  SoftDeletes.
- Se registraron las decisiones aprobadas y la diferencia frente al criterio
  inicial de Semana 02 (sin índices únicos) en decisiones-tecnicas.md.

### Archivos

- Nuevos: `app/Models/TrackSection.php`, `database/factories/TrackSectionFactory.php`,
  `database/migrations/2026_10_29_221616_create_track_sections_table.php` y
  `tests/Feature/Models/TrackSectionTest.php`.
- También quedan sin seguimiento, como parte del bloque previo conservado:
  modelos/factories/migraciones de Track y TrackSwitch, pruebas de ambos y
  `tests/Feature/Database/TrackMigrationsTest.php`.
- Modificados en este ajuste: modelos Track/TrackSwitch, migraciones
  `2026_10_29_212111_create_tracks_table.php` y
  `2026_10_29_212112_create_track_switches_table.php` para índices únicos, pruebas
  correspondientes, `Plant.php` (relaciones previas), y los tres documentos de
  datos, decisiones y estado.

### Verificación

- Suite completa en SQLite `:memory:`: **84 pruebas, 286 aserciones, 0 fallos**.
  Incluye regresión de Semana 01, unicidad por padre, referencias opcionales,
  pertenencia de delimitadores, cambios de delimitadores/vía durante edición,
  estados inactivos, FKs y restricción de borrado.
- `DatabaseTestCase` validó `APP_ENV=testing`, conexión efectiva SQLite
  `:memory:`, URL vacía y `foreign_keys=1` antes de migrar.
- Pint (`--format agent` sobre archivos afectados y `--dirty --format agent`) y
  `git diff --check` pasaron.
- MariaDB se consultó solo para confirmar versión, historial de estas migraciones
  y ausencia de tablas. No se aplicaron migraciones ni se modificaron datos.
- Pendiente en MariaDB: revisar SQL y comprobar índices únicos compuestos, tipos
  unsigned, longitudes, nulabilidad, FKs y colación/caso/acentos. La suite SQLite
  no acredita esos detalles del motor MariaDB.

Comando de suite ejecutado, tras comprobar que el archivo de caché de configuración
no existía:

```bash
APP_ENV=testing APP_CONFIG_CACHE=/tmp/kpgroup-mv014-no-config-cache.php DB_CONNECTION=sqlite DB_DATABASE=:memory: DB_URL= DB_FOREIGN_KEYS=true CACHE_STORE=array SESSION_DRIVER=array vendor/bin/phpunit --do-not-cache-result
```

### Comandos propuestos para aplicar en MariaDB, con autorización posterior

Confirmar primero que `mariadb` apunta al destino autorizado y revisar el SQL de
`--pretend`:

```bash
php artisan migrate:status --database=mariadb
php artisan migrate --database=mariadb --path=database/migrations/2026_10_29_212111_create_tracks_table.php --path=database/migrations/2026_10_29_212112_create_track_switches_table.php --path=database/migrations/2026_10_29_221616_create_track_sections_table.php --pretend --no-interaction
php artisan migrate --database=mariadb --path=database/migrations/2026_10_29_212111_create_tracks_table.php --path=database/migrations/2026_10_29_212112_create_track_switches_table.php --path=database/migrations/2026_10_29_221616_create_track_sections_table.php --no-interaction
php artisan migrate:status --database=mariadb
```

Estado en ese corte: MV-011 a MV-014 implementadas y verificadas en SQLite aislada. Las
migraciones no están verificadas en MariaDB hasta que se revisen y apliquen con
autorización. No se avanzó a MV-015; no se creó commit ni se hizo push.
Mensaje de commit propuesto: `feat: implementar tramos y restricciones de vias`.

## Corrección MV-013/MV-014 — identificador manual del tramo — 2026-11-02

Autorización: solicitud adjunta «KP GROUP — Corrección funcional MV-013 / MV-014 —
Desvincular Tramos de Cambios de vía». La aclaración reemplaza el diseño de
referencias opcionales de inicio/fin: un TrackSection pertenece solo a Track; su
nombre manual puede contener identificadores como `C1-C2`, `C1-V2` o `C4-Patio` y
no crea relaciones con TrackSwitch, vías nombradas o lugares en sus extremos.

- Se retiraron de `TrackSection` las relaciones/campos `start_switch_id` y
  `end_switch_id`, así como los atributos de factory y validaciones asociadas.
  `track_id`, `name`, `code`, estado, unicidad y reglas de altas activas se
  mantienen.
- Migración incremental añadida:
  `2026_11_02_200932_remove_switch_references_from_track_sections_table.php`.
  Antes de alterar el esquema, aborta si alguna referencia no es nula; conserva
  filas y demás atributos. Su reversión vuelve a crear columnas nullable vacías,
  por lo que no recuperaría valores eliminados.
- La consulta de solo lectura a MariaDB confirmó las tres migraciones originales
  registradas en batch 4, `total_sections=0`, `sections_with_start_switch=0` y
  `sections_with_end_switch=0`. La tabla tiene índices individuales para las dos
  FKs, que la migración elimina junto con dichas FKs/columnas.
- Suite completa aislada SQLite `:memory:`: **78 pruebas, 274 aserciones, 0 fallos**.
  Incluye eliminación/restauración de columnas y preservación de los datos de un
  tramo con referencias nulas. Pint (`--dirty --format agent`), `git diff --check`
  y `php -l` de la migración y modelo pasaron.
- Vista `--pretend` MariaDB completada. SQL emitido: comprobación de referencias
  no nulas; `ALTER TABLE track_sections DROP FOREIGN KEY` para ambas FKs; `DROP
  INDEX` para ambos índices individuales; y `DROP start_switch_id, DROP
  end_switch_id`. El modo pretend no aplicó cambios.
- Comando exacto propuesto, únicamente tras autorización para aplicarlo:
  `php artisan migrate --database=mariadb --path=database/migrations/2026_11_02_200932_remove_switch_references_from_track_sections_table.php --no-interaction`.
  No se ejecuta migración correctiva en MariaDB ni se modifican sus datos en esta
  tarea.
- Archivos de modelo, factory, migración, pruebas, y documentos de arquitectura,
  modelo de datos, decisiones y estado actualizados. No se alteran fuentes ni Gantt.

Estado: corrección implementada; actualización en MariaDB pendiente de autorización.
Mensaje de commit propuesto: `fix: desvincular tramos de cambios de via`.

## MV-015/MV-016 — mantenimiento Filament de Vías y Cambios — 2026-11-02

Autorización: solicitud adjunta «KP GROUP — SEMANA 02 — Desarrollo de interfaces
Filament — MV-015 y MV-016». Versiones comprobadas: PHP 8.3, Laravel 13.38.0,
Filament 5.10.3, Spatie Permission 8.3.2 y MariaDB 10.11.14.

### Resultado

- MV-015: Resource de Vías con alta/edición, búsqueda por nombre/código, filtros
  por cliente/planta/estado y acción lógica de activar/desactivar. El formulario
  conserva la Planta histórica actual, limita destinos a infraestructura activa y
  valida unicidad del nombre por Planta. Croquis queda fuera de la UI.
- MV-016: Resource de Cambios de vía con alta/edición, búsqueda por código/nombre,
  filtros por Planta/estado y acción lógica de activar/desactivar. El código se
  conserva como lo captura el usuario y se valida único por Planta.
- Ambos Resources están en español bajo `Configuración`. Selectores muestran
  Cliente y Planta. Avisos informan cuando la infraestructura histórica está
  inactiva; no bloquean otras correcciones del registro.
- Policies aplican view/manage y niegan eliminación física individual, masiva,
  restore y force delete. Supervisor conserva acceso al panel pero no a las rutas
  del catálogo; no se añadieron relaciones con Tramos.
- El modelo impide altas nuevas vinculadas a Planta/Cliente inactivos y también
  impide reasignar una Vía o Cambio a infraestructura inactiva. No modifica hijos
  al desactivar un registro.
- `RolePermissionSeeder` agrega exclusivamente los cuatro permisos aprobados.
  No se ejecutó en MariaDB.

### Verificación y límites

- Pruebas enfocadas: **17 pruebas, 165 aserciones, 0 fallos**. Suite completa:
  **95 pruebas, 443 aserciones, 0 fallos**. La primera corrida encontró una
  expectativa histórica de 29 permisos en la prueba de MV-009/MV-010; se actualizó
  a 33 para Administrador/Jefe, manteniendo Supervisor en 15, y la suite pasó.
- `vendor/bin/pint --dirty --format agent` y `git diff --check` pasaron.
- Las pruebas usan `DatabaseTestCase`, que rechaza cualquier configuración salvo
  `testing` + SQLite `:memory:` con claves foráneas activas.
- Boost confirmó por lectura que las tres migraciones core están registradas en
  MariaDB batch 4 y la corrección MV-013/MV-014 en batch 5; las tablas `tracks`,
  `track_switches` y `track_sections` existen. El esquema leído conserva las
  columnas `sketch_disk`/`sketch_path` y los índices únicos compuestos esperados.
- Boost también confirmó que los cuatro permisos Track aún no existen en MariaDB,
  y que los roles tienen ahora 29 permisos (Administrador/Jefe) y 15 (Supervisor).
  No se ejecutó ninguna migración ni seeder en esta etapa.
- No hubo comprobación manual en navegador. Validar al menos creación, edición,
  filtros y acciones de estado de ambos catálogos, selector histórico con Planta
  inactiva, mensajes duplicados y denegación del Supervisor.

### Archivos

- Nuevos: Resources, esquemas, tablas y páginas de Track/TrackSwitch; Policies
  correspondientes; `tests/Feature/TrackCatalogAuthorizationAndResourcesTest.php`.
- Modificados: `Track.php`, `TrackSwitch.php`, `RolePermissionSeeder.php`, y este
  archivo junto con `docs/decisiones-tecnicas.md`.

Comando recomendado para aplicar permisos, únicamente tras autorización de
escritura y revisión de los efectos de `syncPermissions`:

```bash
php artisan db:seed --class=Database\\Seeders\\RolePermissionSeeder --no-interaction
```

Estado: MV-015/MV-016 implementadas; suite completa pendiente de última corrida.
Mensaje de commit propuesto: `feat: implementar catalogos de vias MV-015 MV-016`.

## MV-017 — administración de Tramos por Vía — 2026-11-02

Autorización: solicitud adjunta «KP GROUP — SEMANA 02 — MV-017 — Implementar
administración de Tramos por Vía». Se conservaron los cambios previos de MV-015/
MV-016 y no se inició MV-018.

### Implementación

- Añadido `SectionsRelationManager` nativo de Filament 5 a la página Editar Vía.
  Permite consultar, buscar, filtrar por estado, crear y editar tramos, además de
  activar/desactivar con notificación en español. No hay acción de eliminación.
- El formulario incluye nombre manual obligatorio (120), código opcional (50) y
  estado activo por defecto. No expone `track_id` ni referencias a TrackSwitch.
  El alta se ejecuta a través de `Track::sections()`; el modelo impide cambiar la
  vía propietaria en cualquier actualización.
- La tabla está scopeada a la Vía propietaria. La Policy de TrackSection reutiliza
  los permisos de Vía existentes. `canViewForRecord()` verifica tipo, existencia,
  página propietaria y permiso del usuario; Supervisor no puede abrir el manager.
- La unicidad `UNIQUE(track_id, name)` existente se valida también en el formulario
  con mensaje en español. Altas para Cliente/Planta/Vía inactivos siguen rechazadas
  por el modelo. Aviso en la edición de Vía inactiva; se preservan y pueden editarse
  sus tramos históricos. No se añadieron permisos, Resources globales ni migraciones.

### Verificación

- Pruebas enfocadas: **10 pruebas, 95 aserciones, 0 fallos**. Suite completa:
  **105 pruebas, 538 aserciones, 0 fallos**. `vendor/bin/pint --dirty --format
  agent` y `git diff --check` pasaron.
- Las pruebas usan `DatabaseTestCase` y SQLite `:memory:` con FK activadas.
- Boost confirmó por lectura la migración de TrackSection registrada en batch 4
  y la corrección de referencias en batch 5. MariaDB contiene `track_sections` con
  columnas `track_id`, `name`, `code`, `active`, timestamps; índice único
  `(track_id, name)` y FK restrictiva a `tracks`. No se realizaron escrituras,
  migraciones ni seeders en MariaDB.
- Manual en navegador pendiente: abrir una Vía, consultar/filtrar/buscar tramos,
  crear y editar, probar duplicado, cambiar estado, verificar Vía inactiva y
  confirmar denegación de Supervisor.

Archivos nuevos: `SectionsRelationManager.php`, `TrackSectionPolicy.php` y
`tests/Feature/SectionsRelationManagerTest.php`. Modificados: `TrackResource.php`,
`TrackForm.php`, `TrackSection.php`, además de este archivo y
`docs/decisiones-tecnicas.md`.

Estado: MV-017 implementada y verificada en SQLite aislada. La validación manual
en navegador continúa pendiente.
Mensaje de commit propuesto: `feat: administrar tramos desde vias MV-017`.

## Ajustes MV-015/MV-017 — catálogo independiente y código único por Planta — 2026-11-03

Autorización: solicitud adjunta «KP GROUP — Ajustes de interfaces MV-015 y
MV-017». Se preservan las modificaciones previas sin commit y no se inicia MV-018.
Versiones confirmadas por Boost: PHP 8.3, Laravel 13.38.0, Filament 5.10.3,
Spatie Permission 8.3.2 y MariaDB 10.11.14.

### Implementación

- Se agrega `TrackSectionResource` en `Configuración > Tramos`, con páginas de
  listado, creación y edición. Convive con `SectionsRelationManager` en Editar Vía.
  Ambas interfaces conservan validación y Policy comunes, sin eliminación física.
- Selector con etiquetas Cliente — Planta — Vía; en creación limita opciones a
  infraestructura activa. En edición muestra la Vía propietaria deshabilitada;
  la regla Eloquent de MV-017 continúa bloqueando reasignación. Tabla con Cliente,
  Planta, Vía, tramo, código, estado, búsqueda por nombre/código y filtros por
  Planta/Vía/estado.
- `TrackForm` valida código nullable único dentro de la Planta y conserva el
  código actual al editar. Migración incremental
  `2026_11_03_163105_add_plant_code_unique_to_tracks_table.php` agrega
  `UNIQUE(plant_id, code)` sin cambiar la migración original ni reconstruir la
  tabla; conserva `UNIQUE(plant_id, name)`.

### Consulta MariaDB y verificación

- Consulta Boost solo lectura ejecutada: `SELECT plant_id, code, COUNT(*) AS
  occurrences FROM tracks WHERE code IS NOT NULL GROUP BY plant_id, code HAVING
  COUNT(*) > 1 ORDER BY plant_id, code`. Resultado: `[]` (ningún código no nulo
  duplicado por Planta). Se confirmó `code` nullable y el índice único existente
  `(plant_id, name)`. No se modificaron datos, no hubo seeders y la migración
  nueva no se aplicó en MariaDB.
- Pruebas enfocadas SQLite `:memory:`: **32 pruebas, 375 aserciones, 0 fallos**,
  incluyendo `SectionsRelationManager` y la migración incremental.
- Suite completa aislada: **110 pruebas, 643 aserciones, 0 fallos**. La corrida
  usó `APP_ENV=testing`, conexión efectiva SQLite `:memory:`, URL vacía y FK
  activadas mediante `DatabaseTestCase`; se comprobó que el archivo de caché
  indicado no existiera antes de arrancar.
- Pruebas enfocadas para el catálogo y regresiones relacionadas: **33 pruebas,
  377 aserciones, 0 fallos**; el catálogo por sí solo: 5 pruebas.
  Pint `--dirty --format agent`, `php -l` para PHP añadidos/modificados y
  `git diff --check` pasaron.
- Verificación visual en navegador pendiente. Revisar **Configuración > Tramos**
  para alta, tabla, búsqueda, filtros, edición y cambio de estado; después abrir
  **Configuración > Vías > Editar Vía** y confirmar el Relation Manager. Verificar
  la denegación de Supervisor y el selector/propiedad de Vía con Administrador o
  Jefe de supervisores.

Comando exacto propuesto para aplicar la migración en MariaDB solo con autorización
posterior y destino confirmado:

```bash
php artisan migrate --database=mariadb --path=database/migrations/2026_11_03_163105_add_plant_code_unique_to_tracks_table.php --no-interaction
```

Archivos de esta ampliación: Resource, formulario, tabla y páginas de Tramos;
migración compuesta; ajuste de `TrackForm`; pruebas `TrackSectionCatalogTest` y
actualización de `TrackMigrationsTest`/expectativa en prueba de catálogo de Vías;
modelo de datos, decisiones y este estado. No se cambia `track_sections`, el seeder,
Gantt, fuentes ni `.env`; no hubo commit o push.

Mensaje de commit propuesto: `feat: añadir catálogo de tramos y unicidad de código por planta`.

## Corrección MV-017 — códigos únicos por Vía en Tramos — 2026-11-03

Autorización: solicitud adjunta «KP GROUP — Corrección MV-017 — Validación de
códigos únicos por Vía en Tramos». Se preservan los cambios anteriores sin commit.

### Resultado

- El campo opcional `code` ahora valida unicidad por `track_id` al crear y editar
  desde el catálogo independiente y el Relation Manager. La edición ignora el
  propio Tramo; el Relation Manager usa el registro propietario para determinar
  la Vía, no un dato del formulario. Se mantiene la unicidad del nombre.
- Nueva migración incremental
  `2026_11_03_180740_add_track_code_unique_to_track_sections_table.php` agrega
  `UNIQUE(track_id, code)` y su `down()` elimina solo ese índice. Antes de alterar
  el esquema comprueba duplicados y, si hay, aborta indicando Vía, código, total e
  IDs. Conserva la tabla y `UNIQUE(track_id, name)`.
- La consulta MariaDB de solo lectura indicada en la solicitud halló un grupo:
  `track_id=1`, `code=t1`, tres registros (`id=1, 3, 4`). La consulta adicional
  de identificadores confirmó esos mismos IDs. No se modificaron códigos ni se
  aplicaron migraciones o seeders en MariaDB.

### Regularización manual pendiente

Revisar los Tramos `1`, `3` y `4` de la Vía `1` con el responsable y determinar
el código correcto para cada uno. Actualizar manualmente los registros aprobados,
sin borrar ni desactivar registros, y volver a ejecutar la consulta agrupada de
duplicados. La migración solo podrá aplicarse cuando la consulta devuelva cero
filas. Su guard también volverá a listar IDs si quedan duplicados.

### Verificación

- Pruebas enfocadas SQLite `:memory:`: **19 pruebas, 282 aserciones, 0 fallos**.
  Suite completa aislada: **113 pruebas, 713 aserciones, 0 fallos**. `DatabaseTestCase`
  validó `APP_ENV=testing`, SQLite `:memory:`, URL vacía y claves foráneas
  activas; se comprobó que el archivo de caché configurado no existiera.
- `vendor/bin/pint --dirty --format agent`, `php -l` de los PHP relevantes y
  `git diff --check` pasaron.
- No se hizo revisión en navegador; comprobar creación/edición desde ambos puntos
  de entrada, códigos duplicados, mismo código entre Vías y códigos NULL.

Comando para aplicar tras regularizar y volver a verificar los datos, sujeto a
autorización posterior y confirmación del destino MariaDB:

```bash
php artisan migrate --database=mariadb --path=database/migrations/2026_11_03_180740_add_track_code_unique_to_track_sections_table.php --no-interaction
```

Archivos: ambos formularios, migración nueva y prueba de su guard, pruebas del
catálogo/Relation Manager y migración, modelo de datos, decisiones y este estado.
No se modifica el modelo funcional ni se inicia MV-018.
Mensaje de commit propuesto: `fix: validar codigos de tramo unicos por via`.

## MV-018 — croquis técnicos privados en GCS — 2026-11-17

La autorización posterior del responsable confirmó Google Cloud Storage y
`MAINTENANCE_IMAGE_DISK`; el bloqueo histórico de facturación queda reemplazado
por la decisión de MV-018 en `decisiones-tecnicas.md`. Se implementó carga y
reemplazo desde la edición de Vías, con JPEG/PNG/WebP, máximo configurable de
10 MB y control de MIME real, extensión, archivo vacío, integridad, dimensiones
y píxeles. El archivo se preserva exactamente como se recibe, sin compresión,
conversión ni redimensionamiento.

La ruta del objeto es privada y generada por servidor bajo
`mantenimiento-vias/croquis/vias/{track_id}/`; la referencia se guarda en los
campos existentes `sketch_disk` y `sketch_path`. La nueva referencia se confirma
en transacción; si esa confirmación falla se intenta limpiar exclusivamente el
objeto nuevo sin referencia. Los croquis previos no se eliminan todavía. La
consulta se realiza por una ruta autenticada que vuelve a aplicar
`TrackPolicy::view` y transmite el contenido en stream; no hay URL pública ni
firmada persistida.

Evidencia automatizada: `tests/Feature/TrackSketchTest.php` usa SQLite en memoria
y `Storage::fake('gcs')` para validar conservación binaria PNG/WebP, ruta única,
rechazos y preservación de la referencia previa, lectura privada por rol y flujo
Filament de edición. No se ejecutaron cargas reales a GCS, migraciones ni cambios
en MariaDB operativa. Pendiente: comprobación manual en navegador autenticado y
prueba controlada contra el bucket autorizado, incluida la disponibilidad real de
`temporaryUrl()` si se quisiera adoptar en el futuro.

### Corrección MV-018-A — persistencia y creación — 2026-11-17

La revisión del flujo Filament identificó que `FileUpload::storeFiles(false)`
entrega un `TemporaryUploadedFile` local al hook de la página y no guarda por sí
mismo en GCS. El formulario original ocultaba ese campo al crear una Vía, por lo
que `CreateTrack` no tenía ningún hook para adjuntarlo. En edición, el resultado
de `TrackSketchStorage::replace()` no se comprobaba como referencia recién
persistida ni se reasignaba al registro de la página; una carga física no era una
confirmación suficiente del flujo completo.

`TrackSketchStorage` ahora valida antes de crear o editar y, después de la
transacción corta de referencia, recarga y compara `sketch_disk`/`sketch_path`.
Solo devuelve éxito cuando ambas columnas coinciden con el nuevo objeto. Ante un
fallo de esa persistencia, elimina exclusivamente el objeto recién subido si no
quedó referenciado. `CreateTrack` recibe el temporal, crea primero la Vía para
obtener el ID y después adjunta el croquis; si la carga o la referencia falla,
compensa eliminando únicamente la Vía recién creada sin croquis ni tramos. No se
mantiene una transacción MariaDB durante la transferencia remota y no se eliminan
croquis anteriores.

La prueba de integración `TrackSketchTest` cubre ahora alta sin croquis, alta con
referencia y consulta privada, alta fallida por disco y por persistencia de
referencia, primera carga, reemplazo y preservación del objeto previo. La
validación manual contra GCS y el navegador sigue pendiente; MV-018 no se declara
cerrada hasta contar con esa evidencia.

### MV-018-B — defectos reproducidos y corrección pendiente de validación real

Fecha: 2026-11-17. Estado: listo para pruebas controladas; MV-018 no está cerrado.
La explicación de MV-018-A sobre reasignar el modelo fue insuficiente: no
demostraba la causa de las columnas NULL. Esta revisión sí reprodujo dos defectos
antes de corregirlos, sin escribir en GCS ni MariaDB operativa.

| Hipótesis | Comprobación y resultado |
|---|---|
| Falta una ruta | `route:list` confirma creación/edición, consulta privada y endpoints Livewire de actualización, carga y previsualización. No se atribuye el 404 manual a una ruta ausente. |
| El proveedor cierra el stream antes de persistir | El SDK instalado usa `Utils::streamFor()` en `AbstractUploader`; el destructor de `GuzzleHttp\\Psr7\\Stream` cierra el recurso. La prueba usa el `MultipartUploader` real con transporte HTTP simulado y confirma ese cierre. El `fclose()` incondicional anterior interrumpía el servicio antes de guardar las columnas; el disco falso local no reproduce ese comportamiento por sí solo. |
| La compensación provoca un 404 posterior | Una prueba de creación fallida seguida por otra petición del mismo componente devolvió HTTP 404: el snapshot conservaba el Track eliminado. Ahora se limpian `$record` y el modelo del formulario después de compensar; el reintento crea una sola vía. |
| FileUpload sube dos veces o pierde el temporal | `storeFiles(false)` evita el guardado definitivo automático; no existe callback personalizado ni `dehydrated(false)`. Las pruebas usan `set('data.sketch_upload', [$file])`, que atraviesa la carga temporal de Livewire, verifican cero objetos definitivos antes de guardar y uno por carga confirmada. |
| Un observer, fillable o conexión diferente borra las columnas | Track admite ambos campos, no tiene mutadores de croquis ni observers registrados; su evento de actualización valida cambio de Planta. La lectura operativa confirma `kp_mantenimiento_vias`, tres vías y cero referencias. Esto no demuestra la configuración de una sesión web concreta; falta contrastarla con la petición manual. |

Correcciones en `TrackSketchStorage`: cierre condicionado a `is_resource`,
compensación también ante escritura parcial del proveedor, comprobación del
retorno de `save()`, recarga/verificación bajo el mismo lock y conservación de
todos los objetos anteriormente referenciados. Comprobar la referencia dentro
del bloqueo evita confundir un reemplazo concurrente posterior con un fallo del
guardado propio. No hay transferencia remota dentro de la transacción de las
páginas; estas deshabilitan explícitamente la transacción exterior Filament.

`CreateTrack` redirige explícitamente a edición. Si no puede compensar porque
existen referencias, informa que la vía quedó registrada y dirige a su edición;
no confirma éxito completo ni intenta otra alta. La compensación solo admite el
modelo recién creado y sin croquis/tramos; las restricciones FK siguen vigentes.
Los errores de archivo usan `data.sketch_upload`, visible junto al campo.

`config/livewire.php` fija los temporales en el disco local, independientemente
del disco global; FileUpload también usa local y mantiene `storeFiles(false)`.
Livewire conserva su limpieza automática de temporales locales; los fallidos
siguen disponibles para reintento mientras no expiren. No se modifica el disco
global ni se introducen consultas GCS al renderizar listados.

La edición muestra **Ver croquis** en nueva pestaña con `tracks.sketch.show`,
solo con ambas referencias y autorización `view`. Sin referencia muestra
**Esta vía no tiene un croquis registrado.** El controlador conserva streaming
del original y autorización; un fallo del proveedor devuelve 503 con mensaje en
español, en lugar de ocultarlo como 404. Se mantiene 404 para ausencia de referencia.

Diagnóstico: logs `track_sketch.failed` distinguen `storage` de `reference`, con
ID, clase de excepción, conexión y huella del nombre de BD. Los eventos
`cleanup_failed`, `compensation_failed`, `page_failed` y `read_failed` identifican
las demás etapas. No se registran mensajes arbitrarios del proveedor, tokens,
cookies, credenciales, imágenes ni URLs firmadas. Si falla la limpieza por red o
BD, queda advertencia; no se garantiza atomicidad distribuida ante caída del
proceso ni se añade un recolector de objetos históricos.

Pruebas adicionales: cierre de stream del SDK, hidratación/reintento posterior a
compensación, creación→redirección→consulta→reemplazo, referencias persistidas,
acción visible tras recarga, ausencia de duplicación al guardar otra vez, fallo
parcial del proveedor, veto de persistencia, validación antes de insertar,
revocación de permiso y respuesta 503 de consulta. SQLite en memoria con guard
de conexión efectiva y almacenamiento falso; SDK con HTTP sustituido, sin red.

Validación manual pendiente:

1. En una sesión Administrador/Jefe, abrir Crear Vía, seleccionar PNG/JPEG/WebP
   y guardar. «Subida completa» solo confirma el temporal. Confirmar redirección
   a edición, ambas columnas en BD y un único objeto definitivo con el ID creado.
2. Abrir **Ver croquis**, ampliar el original, recargar edición y reemplazar.
   Confirmar nueva referencia y conservación del objeto anterior.
3. Para cualquier 404, DevTools → Network → Preserve log: guardar método, ruta,
   estado, iniciador y etapa del fallo. Distinguir `update`, `upload-file`,
   `preview-file`, redirección de edición y `vias/{id}/croquis`; no compartir
   cookies, tokens, payload completo ni HAR sin depurar.
4. La petición HTTP exacta del fallo manual inicial aún no se capturó. El 404
   reproducido ocurre al rehidratar tras una compensación, y no prueba por sí
   solo qué petición produjo la ventana superpuesta observada.

El archivo accidental `elect('id', 'name', 'sketch_disk', 'sketch_path')` no figura
en el estado Git inspeccionado. Se conservaron los cambios anteriores; no hubo
commit, push, migración operativa ni operación sobre objetos reales de GCS.

Resultados de esta revisión: `php artisan test --filter=TrackSketch`: **18
pruebas, 136 aserciones, sin fallos**. `php artisan test`: **370 pruebas, 362
aprobadas, 8 omitidas, 1,993 aserciones**. Las pruebas optativas MariaDB siguen
sin opt-in; no se ejecutaron contra la base operativa. `pint --dirty` y
`pint --test --dirty`, sintaxis de los archivos principales y `git diff --check`
correctos. `vendor/bin/pint --test` global señala formato preexistente en
`bootstrap/providers.php` (imports); el archivo está sin cambios y fuera del
alcance, por lo que no se corrige en MV-018-B. No se limpiaron cachés.

## MV-019 — validación de integridad y seguridad — 2026-11-04

Autorización: solicitud adjunta «KP GROUP — SEMANA 02 — MV-019 y MV-020». Se revisaron AGENTS.md, PLANS.md, dominio, documentación, Resources, Policies, modelos, migraciones, factories, seeders y pruebas. Boost confirmó PHP 8.3, Laravel 13.38.0, Filament 5.10.3, Spatie Permission 8.3.2 y MariaDB 10.11.14.

### Matriz de validación

| Área | Resultado comprobado |
|---|---|
| Relaciones | `Client 1:N Plant`, `Plant 1:N Track/TrackSwitch` y `Track 1:N TrackSection`; `TrackSwitch` no es hijo de vía ni contiene tramos. |
| Integridad | FKs restrictivas en `plants.client_id`, `tracks.plant_id`, `track_switches.plant_id` y `track_sections.track_id`; sin borrado físico en Policies ni Resources. |
| Unicidad | MariaDB tiene `UNIQUE(plant_id, name)` y `UNIQUE(plant_id, code)` para vías, `UNIQUE(plant_id, code)` para cambios y `UNIQUE(track_id, name)` para tramos. SQLite cubre además `UNIQUE(track_id, code)`. |
| Estado e histórico | Altas en infraestructura inactiva se rechazan; desactivar conserva los registros relacionados; acciones Filament activan/desactivan sin eliminar. |
| Autorización | Administrador y Jefe de supervisores tienen permisos de administración; Supervisor no tiene permisos de catálogos, ni acceso por URL directa ni por solicitudes Livewire. Policies protegen operaciones, y las acciones personalizadas verifican `update`. |

### MariaDB: resultado y pendiente

Las consultas de solo lectura confirmaron 2 clientes, 2 plantas, 2 vías, 2 cambios y 5 tramos. No hay grupos duplicados no nulos de código de tramo actualmente. No obstante, la migración `2026_11_03_180740_add_track_code_unique_to_track_sections_table.php` no figura en `migrations`; por ello MariaDB aún no tiene el índice `UNIQUE(track_id, code)`. La migración no se ejecutó: requiere autorización separada y revisión del destino. No se aplicaron migraciones, seeders, cambios de datos ni operaciones destructivas.

### Automatización ejecutada

- Suite completa con `testing` + SQLite `:memory:` y FK activadas: **113 pruebas, 713 aserciones, 0 fallos**.
- `vendor/bin/pint --dirty --format agent`: correcto.
- `php -l` sobre `app/`, `database/migrations/` y `tests/`: sin errores.
- `git diff --check`: correcto.

No se agregaron pruebas: las existentes ya cubren los casos de MV-019, incluida la salvaguarda de la migración pendiente de códigos de tramo.

## MV-020 — demostración funcional y documentación — 2026-11-04

Los módulos disponibles para Dirección son Clientes, Plantas, Vías, Cambios de vía y Tramos, tanto desde la Vía como desde el catálogo independiente. El flujo de croquis privado de MV-018 requiere una sesión autorizada y un bucket GCS controlado; su comprobación visual/manual sigue pendiente. Usar datos efímeros de SQLite `:memory:` o un entorno de demostración aislado autorizado; no ejecutar seeders ni insertar datos de demostración en MariaDB de desarrollo.

### Guion propuesto para Dirección

1. Iniciar sesión como Administrador o Jefe de supervisores y abrir Configuración.
2. Registrar un Cliente activo y una Planta activa vinculada; mostrar el historial al desactivar/reactivar un catálogo, sin borrar filas.
3. En la Planta, registrar una Vía y un Cambio de vía; intentar repetir el nombre de la Vía o el código del Cambio para mostrar la validación.
4. Desde Editar Vía, crear un Tramo y probar nombre/código duplicado dentro de esa Vía; mostrar que el mismo código puede usarse en otra Vía y que el Tramo no se relaciona con Cambios.
5. Abrir Configuración > Tramos, crear y editar un segundo Tramo con el selector Cliente — Planta — Vía, filtros y búsqueda.
6. Activar/desactivar una Vía, Cambio y Tramo para mostrar conservación histórica.
7. Iniciar sesión como Supervisor e intentar abrir una URL directa de catálogo: el acceso debe ser denegado. Cerrar indicando que no se muestra ningún flujo de croquis ni integración cloud.

### Estado de cierre parcial de Etapa 1

| MV | Estado al 2026-11-04 |
|---|---|
| MV-011 | Diseño de vías: implementado y verificado en SQLite. |
| MV-012 | Modelo y migración de vías/cambios: implementado; MariaDB conserva el esquema base aplicado. |
| MV-013 | Diseño de tramos: implementado y verificado en SQLite. |
| MV-014 | Modelo y migración de tramos: implementado; MariaDB conserva el esquema base aplicado. |
| MV-015 | Administración Filament de vías: implementada y cubierta por pruebas; revisión visual manual pendiente. |
| MV-016 | Administración Filament de cambios: implementada y cubierta por pruebas; revisión visual manual pendiente. |
| MV-017 | Administración de tramos por vía y catálogo independiente: implementada y verificada en SQLite; MariaDB conserva pendiente el índice incremental de código por vía. |
| MV-018 | Pendiente por dependencia externa de Google Cloud Storage. |
| MV-019 | Terminado verificado, con la incidencia MariaDB de migración pendiente registrada. |
| MV-020 | Terminado: documentación y guion de demostración preparados. |

La Etapa 1 no se declara terminada mientras MV-018 y la aplicación autorizada de la migración pendiente de MariaDB continúen abiertas. No se creó commit ni push. Commit propuesto al cierre del bloque: `docs: registrar validacion y demostracion de etapa 1`.


## MV-021 — diseño documental de Servicio — 2026-11-04

Solicitud autorizada: «KP GROUP — SEMANA 03 — MV-021 — Modelar Servicio de
Mantenimiento». Alcance: análisis y actualización exclusiva de modelo-datos.md,
decisiones-tecnicas.md y este archivo. Inicio: rama `main`, HEAD `b5f24d9`
(`docs: registrar validacion y demostracion de etapa 1`), árbol limpio.

**Estado:** entregable de análisis terminado y contrastado documentalmente;
aprobación funcional del modelo pendiente. No se declara implementación ni
aceptación del modelo. MV-022 y siguientes no se iniciaron.

### Evidencia de inspección

- Leídos AGENTS.md, PLANS.md, índice/reglas de dominio, arquitectura, modelo,
  reglas de negocio, decisiones e historial de estado. Modelos Client, Plant y
  User inspeccionados: relaciones tipadas, Fillable, casts(), HasRoles y acceso
  al panel. Plant conserva su validación existente de Cliente inactivo; no se
  extrapola como comportamiento ya implementado para Servicios.
- Revisados inventario de archivos app/database/routes/tests, rutas web,
  migración de Plant y pruebas relacionadas de Plant. No existen archivos de
  implementación de MaintenanceService en esas rutas. No se ejecutó route:list
  ni la suite; la revisión de rutas fue estática y no valida acceso HTTP.
- PDFs originales extraídos con `pdftotext -layout` y leídos en los apartados
  pertinentes: v1.1 §7 (p. 12), relaciones/acceso y estados; RN-001…003 y
  RC-002/003/029/032…035; planificación de etapa 2 (5–18 noviembre).
- XLSX original leído mediante ZIP/XML, filas MV-021…MV-032, contrastadas con
  el índice CSV. MV-021 y MV-022 figuran el 05/11/2026; MV-023/024 el 06/11,
  MV-025/026 el 09/11, MV-027/028 el 10/11, MV-029/030 el 11/11. Son fechas
  planeadas; esta revisión del 04/11 no altera cronograma ni estados del Gantt.
- `php -v`, `composer -V`, `composer --no-plugins --no-scripts show --direct`
  y `show laravel/boost`; composer.json/lock e instalación coincidentes:
  PHP 8.3.30, Composer 2.10.3, Laravel 13.38.0, Filament 5.10.3,
  Spatie Permission 8.3.2 y Boost 2.10.3.
- Configuración MCP revisada selectivamente: caché array en servidor y subprocesos.
  Boost `application-info`, `database-schema` resumido y detalle de plants,
  `database-query` y `search-docs` disponibles y usados con éxito. Versión por
  SELECT: MariaDB 10.11.14. `plants.id` BIGINT UNSIGNED, con PK; su FK a clients
  restringe borrado/actualización. Consulta a information_schema confirmó ausencia
  de maintenance_services, maintenance_service_supervisors y maintenance_periods.
  No se consultaron datos personales ni se modificó la BD.
- Documentación Laravel 13 consultada para enums/casts, validación y migraciones;
  enlaces y propuestas en decisiones-tecnicas.md. No se instalaron paquetes.

### Resultado y validación

- Tabla completa de nueve atributos, nulabilidad, tipos propuestos, diagrama,
  reglas, índices/restricciones y evaluación de casos A–F documentados.
- Fuente confirma nombres de FK futuros `maintenance_service_id` y secuencia
  principal de estados. Se distinguen de abreviaturas anteriores y de reglas
  adicionales todavía pendientes; se conserva el historial documental.
- Pendientes explícitos: fechas, clasificación de altas con inactividad,
  correcciones históricas, duplicidad/pedido, default, transiciones, `none`,
  vigencia de asignaciones, alcance de borrado y timestamps/auditoría.
- Validación documental: `git diff --check`, revisión de diff, enlaces locales
  nuevos y alcance exclusivo a los tres documentos. Casos A–F revisados como
  diseño, no ejecutados como pruebas funcionales.
- Sin pruebas PHP, migraciones, seeders, compilación, cambios de roles/permisos,
  modelos, Resources ni configuración. No aplica Pint porque no se modificó PHP.
  FKs, enums, fechas y concurrencia deben probarse posteriormente en una BD
  aislada y autorizada; esta revisión no acredita comportamiento funcional.

MV-018 continúa **pendiente de autorización corporativa de Google Cloud Storage**
y no bloquea este análisis. Se conservan los pendientes previos de Etapa 1;
MV-021 no los revalida ni los resuelve.

Siguiente actividad: **MV-022 — Crear migración y modelo de Servicios**, después
de revisar/aprobar el modelo y resolver decisiones que afecten esquema/altas.
Recomendación: implementación mínima de Servicio y relación con Plant; dejar
Resource para MV-023, estados detallados para MV-024, asignaciones para MV-025/026
y Periodos para MV-029/030. No iniciar ninguna en este bloque.

Commit documental propuesto (no realizado):
`docs: definir modelo de servicio de mantenimiento MV-021`.
Sin commit ni push. Trabajo detenido al entregar MV-021 para revisión.


## MV-021 / MV-029 / MV-030 — actualización funcional registrada — 2026-11-04

Decisión aprobada el 4 de noviembre de 2026 por el usuario responsable del
proyecto, mediante la solicitud «Actualización de decisión funcional
MV-021 / MV-029 / MV-030». Estado: **registrada documentalmente; implementación
pendiente en MV-029/MV-030**. La aprobación se limita a la periodicidad quincenal;
no supone aceptación integral de MV-021 ni inicio de MV-022.

La periodicidad `biweekly` corresponde a **15 días naturales consecutivos**,
contados desde `maintenance_services.start_date`. El primer periodo inicia en
esa fecha y termina 14 días después, con ambos extremos incluidos. Cada periodo
posterior comienza al día siguiente del cierre del anterior. No se utilizan
quincenas de calendario (1–15 y 16–fin de mes).

Ejemplo aprobado para inicio del Servicio el 05/11/2026:

| Periodo | Inicio | Fin (incluido) |
|---|---|---|
| 1 | 05/11/2026 | 19/11/2026 |
| 2 | 20/11/2026 | 04/12/2026 |
| 3 | 05/12/2026 | 19/12/2026 |

La implementación corresponde a **MV-029/MV-030**, no a MV-021 ni MV-022.
Permanecen pendientes de definición:

- Tratamiento del último periodo parcial.
- Fechas de corte de reportes semanales y mensuales.
- Reglas para cambios posteriores de periodicidad.
- Recordatorios automáticos de captura por correo.

Se actualizaron exclusivamente `docs/modelo-datos.md`,
`docs/decisiones-tecnicas.md` y este archivo mediante secciones posteriores,
conservando el historial y los cambios de MV-021 ya presentes al inicio.
`git status --short` inicial mostró esos tres documentos modificados.
Verificación: revisión del diff y `git diff --check` sin errores.
No se ejecutaron pruebas funcionales ni se desarrollaron generación de periodos,
migraciones, modelos, formularios o notificaciones. No se alteró el Gantt ni la
base de datos. Sin commits ni push. MV-018 conserva su pendiente corporativo de
Google Cloud Storage y no bloquea esta actualización documental.

## MV-022 — modelo de Servicios verificado en SQLite — 2026-11-04

Autorización: solicitud «Semana 03 — MV-022». Rama main, HEAD b5f24d9;
los tres documentos de MV-021 ya estaban modificados y se conservaron íntegros.
Las fuentes, modelos Client/Plant/Track, factories y DatabaseTestCase se revisaron
junto con los resultados de inspección MV-021 de esta sesión. Boost search-docs
confirmó eventos Eloquent, enum casts y migraciones para Laravel 13.

MV-021 queda aprobado con planned, altas bajo Cliente/Planta activos, nombres y
pedidos repetibles, conservación sin borrado físico, fechas finales opcionales
no anteriores al inicio y timestamps Laravel. Alcance ejecutado: solo MV-022.

### Archivos

Creados:

- app/Models/MaintenanceService.php.
- app/ReportFrequency.php y app/MaintenanceServiceStatus.php.
- database/factories/MaintenanceServiceFactory.php.
- database/migrations/2026_11_04_201927_create_maintenance_services_table.php.
- tests/Feature/Models/MaintenanceServiceTest.php.

Modificados: app/Models/Plant.php (solo relación maintenanceServices),
docs/modelo-datos.md, docs/decisiones-tecnicas.md y este archivo.
Sin cambios de permisos, roles, configuración, fuentes originales ni Gantt.

### Verificación y límites

- Inspección Boost de solo lectura: no existía maintenance_services en MariaDB;
  tampoco había migración de Servicios en el repositorio. Se creó una nueva.
  El historial de migraciones consultado contiene los índices incrementales de
  Vías/Tramos en lotes 6 y 7. Esta lectura actualiza la evidencia histórica de su
  registro, pero no ejecutó esas migraciones ni revalidó su comportamiento.
- Migración aplicada exclusivamente por pruebas en SQLite :memory:.
  DatabaseTestCase verificó configuración testing/sqlite/:memory:/FK y, antes de
  migrar, PDO sqlite, archivo vacío en PRAGMA database_list y foreign_keys=1.
- Pruebas enfocadas: **29 pruebas, 72 aserciones, todas aprobadas**.
- Suite completa: **142 pruebas, 785 aserciones, todas aprobadas**. Sin errores
  ni advertencias reportados por el runner. Incluye regresión de catálogos previos.
- Cobertura: relaciones y aislamiento por Planta, FK nula/inexistente, borrado
  restringido de Planta, campos obligatorios/longitudes, límites de fechas,
  validación al editar fechas, enums/casts, defaults de BD/modelo, timestamps,
  altas rechazadas bajo inactividad aun con relaciones previamente cargadas,
  duplicados simultáneos, conservación histórica y rechazo de borrado de instancia.
- Pint --dirty --format agent ejecutado; git diff --check sin errores.
- Restricciones físicas en SQLite: PK, FK, NOT NULL y default planned; sin UNIQUE
  adicional ni CHECK. MariaDB previsto con tipos y longitudes aprobados; no
  ejecutado ni validado allí. Validaciones Laravel de nombres, pedido, fechas y
  dominios no equivalen a garantías físicas para SQL directo.
- CHECK no añadido por diferencias de DDL y falta de validación física MariaDB;
  decisión detallada en decisiones-tecnicas.md. Eventos omitidos por operaciones
  masivas/silenciosas o SQL no protegen validación/borrado. La comprobación de
  infraestructura activa no garantiza atomicidad ante desactivación concurrente.
- La factory admite overrides y campos opcionales nulos; no inventa periodos,
  asignaciones, estados automáticos ni unicidad de nombre/pedido.

Comando de suite ejecutado, tras comprobar que no existía el archivo de caché:

```bash
APP_ENV=testing APP_CONFIG_CACHE=/tmp/kpgroup-mv022-no-config-cache.php DB_CONNECTION=sqlite DB_DATABASE=:memory: DB_URL= DB_FOREIGN_KEYS=true CACHE_STORE=array SESSION_DRIVER=array vendor/bin/phpunit --do-not-cache-result
```

### Aplicación posterior, NO ejecutada en este bloque

Antes de aplicar: autorización de escritura, conexión efectiva de destino
confirmada sin exponer credenciales, revisión del SQL y validación en MariaDB
exclusiva de pruebas. No ejecutar migraciones pendientes ajenas al alcance.
Comandos propuestos para MariaDB de desarrollo, sujetos a esa autorización:

```bash
php artisan migrate:status --database=mariadb --no-interaction
php artisan migrate --database=mariadb --path=database/migrations/2026_11_04_201927_create_maintenance_services_table.php --pretend --no-interaction
php artisan migrate --database=mariadb --path=database/migrations/2026_11_04_201927_create_maintenance_services_table.php --no-interaction
php artisan migrate:status --database=mariadb --no-interaction
```

Verificar allí tipos unsigned, longitudes bajo modo SQL efectivo, nulabilidad,
default e integridad FK; SQLite no acredita esas propiedades MariaDB. down()
elimina tabla y datos: no usar rollback sobre información real como operación
inocua. No se ejecutaron migraciones, seeders ni escrituras sobre MariaDB.

### Dependencias futuras

planned es independiente del Programa; order_number no determina acceso.
Periodicidad por Servicio configurada por responsable autorizado, no por Supervisor
al capturar. MV-025…028 implementará asignaciones simultáneas y acceso por vigencia:
abrir directamente una asignación de Servicio única o elegir entre varias, sin
permitir acceso ajeno alterando ID/peticiones. Sin Policies operativas en MV-022.
MV-029/MV-030 implementará los 15 días naturales inclusivos desde start_date para
biweekly, no quincenas calendario; ejemplo aprobado conservado. Último periodo
parcial, cortes semanales/mensuales y cambios de frecuencia siguen pendientes.
none conserva la futura obligación de Periodo vigente. Recordatorios por correo
son requisito futuro dependiente de Periodos y Programa; no implementados.
MV-018 permanece pendiente de autorización corporativa de GCS y no bloquea MV-022.

Estado: **MV-022 implementado y verificado en SQLite aislada; aplicación y
validación MariaDB pendientes**. No se inició MV-023 ni ningún módulo posterior.
Commit propuesto: `feat: implementar servicios de mantenimiento MV-022`.
No se realizó commit ni push.

## MV-023 — módulo administrativo de Servicios — 2026-11-04

Autorización: solicitud «Semana 03 — MV-023». Inicio: rama main, HEAD c00a582
(`feat: implementar servicios de mantenimiento MV-022`), árbol limpio. Se conserva
el historial documental; no se modificaron migraciones ni modelos de MV-022.

### Inspección y alcance implementado

- Revisadas instrucciones y reglas del proyecto, documentación previa y modelos,
  enums/factory, Resources existentes, Policies y RolePermissionSeeder.
  Se consultó Boost search-docs para Filament 5: selectores dependientes, validación,
  enums/HasLabel y autorización de Resources. Versiones de esta sesión:
  Laravel 13.38.0, Filament 5.10.3, Spatie Permission 8.3.2 y PHP 8.3.30.
- Boost, únicamente por lectura, confirmó tabla maintenance_services y migración
  2026_11_04_201927_create_maintenance_services_table registrada en batch 8.
  Actualiza el estado histórico de aplicación pendiente; no se ejecutó ni se
  revalidó físicamente la migración en esta etapa.
- Los permisos existentes service.view/manage se comprobaron en MariaDB: ambos
  para Administrador/Jefe y view para Supervisor. Se reutilizan con condición
  administrativa temporal por rol en Policy. No se modificó el seeder ni los datos.
- Resource modular con tres páginas en Servicios → Servicios de mantenimiento.
  Alta con Cliente auxiliar activo y Planta dependiente; validación de pertenencia
  y activos en servidor. Campos, fechas y periodicidad según MV-022; estado
  forzado planned. Edición de los seis campos administrativos, Planta fija y
  estado informativo. Se descartan campos protegidos manipulados; histórico
  consultable/editable aunque Cliente o Planta estén inactivos.
- Tabla con las ocho columnas solicitadas, búsquedas por nombre/pedido, cuatro
  filtros y orden por fecha inicial. Carga anticipada plant.client evita N+1 en
  esas columnas. Sin acciones de borrado ni transiciones.
- Policy deniega catálogo administrativo al Supervisor incluso con service.view,
  y comprueba roles/permisos en navegación, rutas y acciones. Sin autorización
  operativa por asignaciones; integración definitiva pendiente de MV-027/MV-028.

### Archivos

Creados bajo `app/Filament/Resources/MaintenanceServices/`:

- MaintenanceServiceResource.php.
- Pages/ListMaintenanceServices.php, CreateMaintenanceService.php y EditMaintenanceService.php.
- Schemas/MaintenanceServiceForm.php.
- Tables/MaintenanceServicesTable.php.

También creados: app/Policies/MaintenanceServicePolicy.php y
tests/Feature/MaintenanceServiceResourceTest.php.
Modificados: app/ReportFrequency.php, app/MaintenanceServiceStatus.php (HasLabel),
docs/modelo-datos.md, docs/decisiones-tecnicas.md y este archivo.

### Pruebas y resultados

- Pruebas enfocadas finales: **22 pruebas, 193 aserciones, todas aprobadas**.
- Suite completa: **164 pruebas, 978 aserciones, todas aprobadas**; sin errores
  ni advertencias reportados por el runner.
- Cobertura: ambos roles administrativos, Supervisor con permiso view denegado,
  visitante redirigido, rutas directas, Livewire y revocación de rol antes de
  guardar; campos requeridos/longitudes/fechas, opciones activas y dependientes,
  pertenencia a Cliente, desactivación posterior a abrir formulario, duplicados,
  valores del enum, pedido opcional/fecha de un día, edición histórica,
  manipulación de Planta/estado, filtros/búsquedas y ausencia de borrados.
- Primera corrida enfocada: tres expectativas de prueba fallaron; se corrigieron
  para observar navegación realmente registrada (getNavigationItems construye
  elementos antes de filtrar autorización), enum devuelto por pluck Eloquent y
  comparación de fecha con whereDate en SQLite. No se relajó la autorización ni
  la validación para corregir esas expectativas.
- Pruebas ejecutadas exclusivamente mediante DatabaseTestCase en SQLite :memory:.
  La barrera comprueba configuración efectiva y PDO/PRAGMA antes de migrar.
  RolePermissionSeeder se ejecutó solo dentro de esa base aislada de pruebas.
- Pint --dirty --format agent aplicado; sintaxis `php -l` correcta en los diez
  archivos PHP afectados; git diff --check sin errores. Diff y alcance revisados.
- `php artisan route:list --path=maintenance-services --no-interaction` confirmó
  las tres rutas de listado/alta/edición.

Suite ejecutada tras comprobar ausencia del archivo de caché indicado:

```bash
APP_ENV=testing APP_CONFIG_CACHE=/tmp/kpgroup-mv023-no-config-cache.php DB_CONNECTION=sqlite DB_DATABASE=:memory: DB_URL= DB_FOREIGN_KEYS=true CACHE_STORE=array SESSION_DRIVER=array vendor/bin/phpunit --do-not-cache-result
```

No se ejecutó validación visual manual en navegador ni pruebas funcionales contra
MariaDB. La suite acredita renderizado HTTP/Livewire y comportamiento en SQLite,
no revisión visual responsiva ni garantías de concurrencia MariaDB. Se mantienen
los límites de eventos/SQL directo documentados en MV-022.

### Estado y pendientes

**MV-023 implementado y verificado en SQLite aislada; revisión visual manual
pendiente.** MV-024 no iniciado. Sin transiciones, asignaciones, Periodos, Programa,
recordatorios, actividades, inventario, fotos o reportes. Cambios de fechas y
frecuencia requerirán reglas adicionales cuando existan Periodos operativos.
Quincenas de 15 días naturales desde start_date permanecen para MV-029/MV-030;
none conserva la futura obligación de Periodo vigente. MV-018 sigue pendiente de
autorización corporativa para GCS.

Sin escrituras, migraciones ni seeders en MariaDB; sin cambios a credenciales,
configuración cloud, permisos, roles o cronograma. No hubo commit ni push.
Commit propuesto: `feat: administrar servicios de mantenimiento MV-023`.

## MV-024 — transiciones de Servicio verificadas — 2026-11-06

Solicitud autorizada: «KP GROUP — SEMANA 03 — MV-024 — Validar transición de
estados de Servicio». Se conservaron los cambios pendientes de MV-022/MV-023.
Boost y documentación Laravel 13/Filament 5 se consultaron por lectura; no se
ejecutaron migraciones, seeders ni escrituras en MariaDB.

### Cambios

- `MaintenanceService::canTransitionTo()` y `transitionTo()` centralizan la
  matriz. `transitionTo()` usa transacción y `lockForUpdate()`, reconsulta el
  estado actual, rechaza destinos inválidos y devuelve `false` para el mismo
  estado sin actualizar timestamps.
- `MaintenanceServiceResource::statusActions()` crea las acciones reutilizadas
  por listado y edición: Iniciar (`planned → active`), Finalizar (`active →
  completed`) y Cancelar (`active → cancelled`). Exigen confirmación, Policy
  `update`, validación de dominio y notificación en español.
- No se habilita `planned → cancelled`, ninguna reapertura, transición automática,
  modificación de fechas, generación de Periodos o coordinación con módulos aún
  inexistentes. No se añadieron columnas, estados, permisos ni cambios al seeder.

### Archivos modificados

- `app/Models/MaintenanceService.php`.
- `app/Filament/Resources/MaintenanceServices/MaintenanceServiceResource.php`.
- `app/Filament/Resources/MaintenanceServices/Tables/MaintenanceServicesTable.php`.
- `app/Filament/Resources/MaintenanceServices/Pages/EditMaintenanceService.php`.
- `tests/Feature/Models/MaintenanceServiceTest.php`.
- `tests/Feature/MaintenanceServiceResourceTest.php`.
- Los tres documentos de datos, decisiones y estado.

### Verificación

- Pruebas enfocadas MV-022/MV-023/MV-024: **67 pruebas, 306 aserciones, todas
  aprobadas**.
- Suite completa en SQLite `:memory:` mediante `DatabaseTestCase`: **180 pruebas,
  1,019 aserciones, todas aprobadas**.
- Cobertura nueva: matriz válida e inválida, cancelación desde `planned`, rechazo
  de reaperturas, mismo estado sin timestamp, estados obsoletos/repetidos,
  conservación de Planta/fechas/pedido/frecuencia, registro conservado,
  acciones visibles por estado, notificaciones, autorización Administrador/Jefe,
  denegación Supervisor y regresiones del Resource.
- `vendor/bin/pint --dirty --format agent` pasó; sintaxis PHP y
  `git diff --check` se validaron. SQLite no acredita bloqueo concurrente real de
  MariaDB ni protección de SQL directo.

Estado: **MV-024 implementado y verificado en SQLite aislada**. No se inició
MV-025. Pendientes: decisión sobre `planned → cancelled`, reaperturas, efectos
sobre asignaciones/Periodos y revisión visual manual del panel.

Commit propuesto: `feat: validar transiciones de estados de servicios MV-024`.
Sin commit ni push.
## MV-025 — diseño documental de asignaciones Supervisor–Servicio — 2026-11-06

Solicitud: «KP GROUP — SEMANA 03 — MV-025 — Diseñar asignaciones Supervisor–Servicio». Alcance exclusivamente documental; no se implementaron migraciones, modelos, factories, Resources, Policies, permisos ni datos.

### Inspección y resultado

- Revisados AGENTS.md, PLANS.md, reglas de dominio, arquitectura, modelo de datos, reglas, decisiones e historial. MV-022, MV-023 y MV-024 existen como Servicio, Resource y transiciones; no hay asignaciones implementadas.
- Inspeccionados `User`, `MaintenanceService`, `Plant`, Policy administrativa de Servicio, roles/permisos y rutas. El Supervisor conserva `maintenance.service.view`, pero la Policy administrativa restringe el catálogo a Administrador/Jefe; el acceso operativo por asignación sigue pendiente.
- Fuentes PDF leídas con `pdftotext`: RN-001, RC-002, RC-003, RC-029, RC-032, RC-034 y RC-035, además de cardinalidad, tabla conceptual y acceso §9.1. La fuente confirma `maintenance_service_id`, `user_id`, inicio, fin opcional y `active`.
- Boost MCP de solo lectura confirmó esquema de `maintenance_services` y `users`; `information_schema` confirmó que no existe `maintenance_service_supervisors`. No se escribieron datos.
- Boost `search-docs` consultó relaciones Eloquent con modelo intermedio y transacciones/bloqueo pesimista de Laravel 13. Versiones: Laravel 13.38.0, Filament 5.10.3, Spatie Permission 8.3.2.

### Entregable

Documentados entidad, diagrama, atributos, FKs restrictivas, timestamps, índices, vigencia inclusiva, `active`, relaciones futuras, seguridad y matriz Servicio/Asignación para estados `planned`, `active`, `completed` y `cancelled`. Se separaron reglas confirmadas de propuestas sobre solapamiento del mismo par, contención con vigencia del Servicio, auditoría, rol Supervisor vigente, creación en estados no activos y precedencia `active`/`end_date`.

Casos A–J cubiertos: asignación única, varios Servicios/Plantas, varios Supervisores, cambio temporal, intervalos consecutivos, solapamiento, finalización/cancelación, usuario sin asignaciones, URL ajena y corrección histórica. Dependencias: MV-026 implementará asignaciones; MV-027/028 Policies, scopes y acceso; MV-029/030 Periodos.

### Validación y estado

Solo se modificaron `docs/modelo-datos.md`, `docs/decisiones-tecnicas.md` y este archivo. `git diff --check` pasó y no hay cambios funcionales fuera de esos documentos. No se ejecutaron pruebas PHP, migraciones, seeders ni escrituras MariaDB porque MV-025 es diseño.

Estado: **MV-025 terminado como diseño documental; aprobación del modelo pendiente**. No iniciar MV-026 hasta resolver las decisiones funcionales enumeradas.

Commit documental propuesto: `docs: diseñar asignaciones supervisor servicio MV-025`. Sin commit ni push. MV-018 continúa pendiente de GCS y no bloquea este análisis.

## MV-026 — implementación de asignaciones Supervisor–Servicio — 2026-11-06

Solicitud: «KP GROUP — SEMANA 03 — MV-026 — Implementar asignaciones Supervisor–Servicio con vigencia». Responsable de implementación: Codex. Aprobación funcional: usuario responsable del proyecto.

### Resultado

- Creada la migración de `maintenance_service_supervisors` con `maintenance_service_id`, `user_id`, `start_date`, `end_date`, `active`, timestamps, FKs `ON DELETE RESTRICT` e índices compuestos para Servicio/estado/vigencia y User/estado/vigencia.
- Creado `MaintenanceServiceSupervisor` con fillable explícito, casts, relaciones `service()` y `supervisor()`, validación de existencia, fechas y rol Supervisor `web`, además de protección de histórico ante eliminación Eloquent.
- Añadidas `MaintenanceService::supervisorAssignments()` y `User::maintenanceServiceAssignments()`.
- Creado factory con `forSupervisor()` para usuarios Supervisor preparados.
- No se modificaron roles, permisos, Policies, Resources, formularios, notificaciones, estados de Servicio ni datos MariaDB.

### Validación y límites

Prueba focalizada: **12 pruebas, 27 aserciones, todas aprobadas** mediante `Tests\DatabaseTestCase` en SQLite `:memory:` aislada. Se verificaron vigencias inclusivas, fin abierto y de un día, desactivación con preservación histórica, varios Servicios/Plantas, solapamientos permitidos, historial repetido, FKs, rol requerido, timestamps y ausencia de cambio de estado del Servicio. La validación basada en eventos Eloquent puede omitirse mediante SQL directo o actualizaciones masivas; MV-027/MV-028 deberá validar autorización y alcance en servidor. No se ejecutaron migraciones ni escrituras MariaDB.

Se mantienen pendientes de MV-025: contención con las fechas del Servicio, reglas para estados `planned/completed/cancelled`, solapamientos del mismo par, auditoría adicional, pérdida posterior del rol y precedencia entre `active` y `end_date`. MV-029/MV-030 implementará Periodos; no se generan periodos en este bloque.

Estado: **MV-026 implementado y verificado en SQLite aislada**. No iniciar MV-027 en este bloque.

Commit propuesto: `feat: implementar asignaciones supervisor servicio MV-026`. Sin commit ni push.

## MV-027 — autorización por Servicio vigente verificada — 2026-11-10

Solicitud: «KP GROUP — MV-027 — Aplicar autorización por servicio vigente». Responsable funcional: usuario responsable del proyecto. Implementación: Codex. Estado: **Terminado verificado en SQLite aislada y pruebas HTTP/Livewire**. Se detiene el trabajo en MV-027, sin iniciar MV-028.

### Inspección y resultado

- Inicio en `main`, HEAD `bca3a523a0e682b3b7c4ec84a777238c11fabf15`, árbol limpio. Sin commits ni push de esta actividad.
- PHP 8.3.30, Composer 2.10.3, Laravel 13.38.0, Filament 5.10.3, Spatie Permission 8.3.2 y Boost 2.10.3 contrastados con manifiesto, lock y paquetes instalados. MCP disponible; configuración local conserva caché `array`, también para subprocesos.
- Leídas las fuentes v1.1 sobre roles, RN-001, §9.1, estados y AC-01, además de decisiones MV-024…026. Consulta oficial Boost sobre scopes y seguridad/ciclo Livewire de Filament.
- Supervisor con permiso accede al listado, incluso vacío, y únicamente consulta Servicios con asignación vigente habilitada. Admin/Jefe conservan acceso transversal conforme a permisos. La consulta admite cualquier estado; administración y precondiciones de nueva operación permanecen separadas.
- Vigencia centralizada en `currentFor`; alcance compartido mediante `visibleTo` y `MaintenanceServicePolicy`. Fecha del servidor en **UTC**, confirmada también con `php artisan config:show app.timezone`; no cambia configuración. Los OR están agrupados y se usa existencia sobre una misma asignación, sin duplicados.
- Vista de consulta protegida con infolist, filtros de Cliente/Planta y búsqueda global limitados. Carga anticipada de infraestructura; enlaces de resultados ya filtrados sin consulta por fila. Revocación/vencimiento vuelve a evaluarse en la petición siguiente; acceso directo ajeno 404, administración denegada al Supervisor. Sin cambios de permisos ni roles por asignación.

### Archivos

Creados:

- `app/Filament/Resources/MaintenanceServices/Pages/ViewMaintenanceService.php`.
- `tests/Feature/MaintenanceServiceAuthorizationTest.php`.

Modificados:

- `app/Models/MaintenanceServiceSupervisor.php` y `app/Models/MaintenanceService.php`.
- `app/Policies/MaintenanceServicePolicy.php`.
- `app/Filament/Resources/MaintenanceServices/MaintenanceServiceResource.php`.
- `app/Filament/Resources/MaintenanceServices/Tables/MaintenanceServicesTable.php`.
- `tests/Feature/MaintenanceServiceResourceTest.php`: ajusta expectativas provisionales de MV-023 al nuevo listado permitido y resolución filtrada 404; conserva cobertura administrativa.
- `docs/reglas-negocio.md`, `docs/arquitectura.md`, `docs/modelo-datos.md`, `docs/decisiones-tecnicas.md` y este documento.

### Verificación ejecutada

- `vendor/bin/phpunit tests/Feature/MaintenanceServiceAuthorizationTest.php tests/Feature/MaintenanceServiceResourceTest.php`: **54 pruebas, 365 aserciones, aprobadas**.
- `vendor/bin/phpunit`: **220 pruebas, 1.193 aserciones, aprobadas** (29,844 segundos reportados por PHPUnit).
- Ambas ejecuciones usan `DatabaseTestCase`, que comprueba conexión efectiva SQLite `:memory:`, ausencia de URL y FKs antes de migrar exclusivamente esa BD aislada. Seeders/factories se ejecutaron solo en pruebas, nunca sobre MariaDB.
- `vendor/bin/pint --dirty --format agent`: completado; corrigió orden de imports y estilo en dos archivos. Suite completa ejecutada después del formato.
- `php -l` en los **8 archivos PHP** creados/modificados: sin errores.
- `git diff --check`: sin errores. `php artisan route:list --path=maintenance-services --no-interaction`: cuatro rutas reales (listado, creación, consulta y edición).
- Cobertura: fechas inclusivas, inicio futuro, fin vencido/nulo, desactivación, medianoche UTC; múltiples Servicios/Clientes/Supervisores sin duplicación; filas divididas; permisos/roles y precedencia administrativa; consulta individual y listado; búsqueda/filtros sin filtraciones; URLs y recordKey manipulados; propiedad Livewire record bloqueada; invocación manual de acción; revocación de rol/permiso/asignación y vencimiento con pantalla abierta; estado persistido, Cliente inactivo, preservación de histórico y ausencia de cambios automáticos. Se comprueba también que listado/búsqueda no consulten asignaciones por cada fila.
- Iteraciones iniciales detectaron comparación de fechas SQLite con hora y parámetro de inyección del filtro Filament: corregidos. Se ajustaron pruebas al 404 real de rehidratación filtrada y a invocación manual de acciones sin el helper que exige visibilidad. **Resultado final: cero fallos/errores, sin advertencias ni pruebas omitidas reportadas por PHPUnit.**

### MariaDB, límites y pendientes

Lectura Boost: `SELECT migration, batch FROM migrations WHERE migration LIKE '%maintenance_service%' ORDER BY migration` devolvió Servicios en lote **8** y `2026_11_06_203239_create_maintenance_service_supervisors_table` en lote **9**. MV-026 figura aplicada; esta actividad no ejecutó migraciones, seeders, factories ni escrituras en MariaDB. MV-027 no agrega migraciones ni permisos por aplicar.

No se ejecutaron pruebas funcionales contra MariaDB ni navegador real; las interfaces se ejercitaron mediante HTTP y Livewire sobre SQLite. No se evaluaron planes de ejecución o concurrencia propios de MariaDB. El alcance explícito no altera consultas administrativas de consola; consumidores futuros deberán llamar al scope/Policy. `operate` es una precondición reutilizable sin ruta de captura: los módulos futuros deberán fijar en servidor el permiso de acción y validar Periodo/reglas particulares. No se implementaron módulos ficticios para probarlos.

Pendientes funcionales preservados: excepción de consulta histórica tras vencer, contención por fechas del Servicio, gestión/auditoría de asignaciones y reglas de futuras operaciones/Periodos. Mientras no se apruebe excepción, el histórico se conserva pero el Supervisor necesita asignación vigente para consultarlo. No hay selección de Servicio en sesión ni administración de asignaciones.

Commit propuesto (no ejecutado): `feat: aplicar autorizacion por servicio vigente MV-027`.

## MV-028 — escenarios simultáneos entre Plantas — 2026-11-10

Solicitud: «KP GROUP — MV-028 — Servicios y programa — Probar escenarios simultáneos entre plantas». Responsable funcional: usuario responsable del proyecto. Verificación: Codex. Alcance: integración y regresión de MV-022…027, sin nuevas reglas ni módulos.

### Inspección y preparación

- Rama `main`, HEAD inicial `d80d26de826833732e29e1f3136160a8dfff1894` (MV-027), árbol limpio. No se comprobó publicación remota ni se ejecutaron pull, reset, checkout, commit o push.
- Revisados AGENTS.md, PLANS.md, reglas de dominio/índice, planificación e índice Gantt, arquitectura, modelo de datos, reglas de negocio, decisiones MV-025…027 y estado. El Gantt sitúa MV-028 el 10/11/2026; no se modificó su avance ni planificación.
- Inspeccionados `currentFor`, `visibleTo`, Policy, transiciones, Resource/tabla/vista, relaciones, factories y cobertura existente. Se reutilizan las pruebas de permisos, vigencia, estados, identificadores, acciones y revocación de MV-026/MV-027, sin copiarlas.
- PHP 8.3.30, Composer 2.10.3, Laravel 13.38.0, Filament 5.10.3, Spatie Permission 8.3.2, PHPUnit 12.5.40 y Boost 2.10.3. MCP disponible, configuración con caché en memoria; consulta oficial Boost sobre filtros y reloj de pruebas.
- `php artisan config:show app.timezone --no-interaction` confirmó **UTC**. Reloj fijado en 2026-11-10 12:00:00 UTC y avanzado explícitamente donde corresponde. Laravel limpia Carbon/CarbonImmutable al finalizar cada prueba mediante su ciclo de teardown; no se modifica la zona horaria.
- El nuevo fixture utiliza factories existentes: dos Clientes, Plantas A/B del primero y C del segundo, tres Servicios por Planta (A1…C3), dos Supervisores con conjuntos parcialmente compartidos y usuarios Administrador/Jefe. Las pruebas existentes aportan usuarios sin rol o permiso. Fechas y nombres de escenario explícitos; IDs obtenidos de los modelos, sin depender de valores fijos ni datos reales.
- `DatabaseTestCase` verifica configuración testing/sqlite/:memory:, ausencia de DB_URL, PDO sqlite, archivo vacío en `PRAGMA database_list` y FKs activas **antes de migrar**. Se mantiene ese bloqueo; no se alteró configuración de pruebas.

### Matriz de evidencia

Abreviaturas de clases: **S** = `tests/Feature/MaintenanceServiceSimultaneityTest.php` (nuevo), **A** = `tests/Feature/MaintenanceServiceAuthorizationTest.php`, **R** = `tests/Feature/MaintenanceServiceResourceTest.php`, **M** = `tests/Feature/Models/MaintenanceServiceSupervisorTest.php`. Los nombres siguientes omiten solo el prefijo `test_`.

| Escenario | Resultado esperado y obtenido | Prueba que aporta evidencia |
|---|---|---|
| Varias Plantas del mismo Cliente, distintos Clientes y varios Servicios de una Planta | Supervisor 1 obtiene exactamente A1/A2/B1/C1; Supervisor 2 exactamente A2/C1/C2 | S `partially_shared_sets_remain_exact_across_plants_clients_and_direct_urls` |
| Dos Supervisores y conjuntos parcialmente compartidos | A2/C1 accesibles por ambos; exclusivos aislados; asignación de otro usuario no extiende alcance | S `partially_shared_sets_remain_exact_across_plants_clients_and_direct_urls` |
| Solapamientos, fin nulo y varias filas válidas del mismo par | Coexistencia permitida y conjuntos exactos sin duplicados en tabla ni scope | S `partially_shared_sets_remain_exact_across_plants_clients_and_direct_urls`; M `multiple_services_plants_and_overlapping_assignments_are_allowed` |
| Servicios ajenos en Planta/Cliente con otros autorizados | Cada URL autorizada responde 200 y cada ID restante 404, sin nombre del Servicio ajeno | S `partially_shared_sets_remain_exact_across_plants_clients_and_direct_urls` |
| Búsqueda, filtros, navegación y búsqueda global | Conjunto A1/B1; buscar A2 o filtrar C devuelve vacío; reset restaura A1/B1; opciones solo Cliente Uno y Plantas A/B | S `search_filters_and_navigation_never_expand_the_assigned_set` |
| Desactivar una asignación | A1 pierde acceso en pantalla abierta; B1/C1 conservan acceso; fechas e histórico permanecen | S `deactivation_and_midnight_change_only_the_corresponding_service_access` |
| Fin inclusivo, un día, asignación futura y cambio de día UTC | B1 accesible hasta 23:59:59; a medianoche queda fuera y A2 comienza; C1 continúa; filas no cambian por el reloj | S `deactivation_and_midnight_change_only_the_corresponding_service_access`; A `day_boundaries_use_application_timezone_without_browser_date_override` |
| Historial repetido y continuidad con otra asignación válida | Deshabilitar una fila vigente conserva A1 por la segunda; perder la última lo excluye; siguiente intervalo lo habilita sin borrar las seis filas | S `repeated_intervals_keep_access_until_the_last_valid_assignment_ends` |
| Condiciones repartidas y OR de fin nulo | Ninguna combinación entre filas/usuarios/Servicios concede acceso si no hay una fila válida | A `conditions_cannot_be_combined_across_assignments_users_or_services`; `policy_and_query_enforce_same_inclusive_assignment` |
| Admin/Jefe y permisos/roles | Ambos ven los nueve Servicios; conservar permisos y precedencia sigue siendo obligatorio; sin rol/permiso no hay acceso | S `partially_shared_sets_remain_exact_across_plants_clients_and_direct_urls`; A `administrative_roles_take_precedence_and_still_need_permissions`; `assignment_without_permission_or_supervisor_role_never_grants_access` |
| Supervisor sin administración e identificadores Livewire alterados | Crear/editar/borrar/transicionar denegados; record bloqueado y recordKey ajeno fuera del alcance | A `supervisor_cannot_administer_even_with_manage_permission_and_assignment`; `browser_cannot_replace_locked_record_on_open_page`; `global_search_filters_and_tampered_identifiers_do_not_reveal_foreign_data` |
| Revocación de rol/permiso mientras hay pantalla abierta | Siguiente petición protegida denegada; histórico conservado | A `open_page_reauthorizes_on_next_livewire_request`; R `write_actions_reauthorize_after_role_revocation` |
| Consulta frente a operación en planned/active/completed/cancelled | Consulta con asignación vigente en todos; precondición operativa solo active y con permiso | A `read_access_is_separate_from_new_operation_prerequisites` |
| Finalizar o cancelar un Servicio de otra Planta | A1 pasa de active al destino mediante acción real del Jefe; las asignaciones permanecen idénticas; consulta continúa; operación A1 denegada y C1 permitida, sin alterar C1 | S `terminal_transition_preserves_assignments_and_other_plant_operations`, datasets complete/cancel |

Las comprobaciones de tabla comparan listas completas de IDs ordenados, sin aplicar unique; detectan tanto faltantes/sobrantes como duplicados. La búsqueda global compara URLs exactas ligadas a esos IDs. Las transiciones nuevas preparan Servicios con `planned → active` mediante MV-024 y ejecutan `completeService`/`cancelService` por Livewire; no fuerzan estados terminales en fixtures.

### Archivos, defectos y límites

- Creado únicamente `tests/Feature/MaintenanceServiceSimultaneityTest.php` (cinco métodos, seis casos con el proveedor de finalizar/cancelar).
- Actualizado únicamente este documento. Sin cambios en producción, migraciones, dependencias, permisos, seeders ni configuración.
- **No se detectaron defectos funcionales reproducibles** en esta verificación. La primera ejecución obtuvo 5/6 casos aprobados: una aserción comparaba atributos recién creados (`true`) con persistidos (`1`) y distinto orden de claves. Se corrigió la prueba tomando ambos snapshots desde BD; no fue necesario corregir el producto.
- Pruebas automatizadas HTTP/Livewire/Filament y consultas reales SQLite; **no navegador real ni pruebas contra MariaDB**. No se evaluaron bloqueo/concurrencia entre procesos ni diferencias físicas del motor. Simultaneidad significa vigencias superpuestas y acceso coexistente, no carga concurrente.
- `operate` solo verifica la precondición disponible; no existe interfaz de captura ni prueba de captura completa. Tampoco se creó administración de asignaciones, rutas o acciones ficticias.
- Conservados los pendientes: excepción histórica tras vencimiento, contención por fechas del Servicio, auditoría/gestión de asignaciones y reglas particulares de Periodos/captura. No se transforman en reglas aprobadas ni se implementan excepciones.
- Todas las migraciones/seeders/factories de estas ejecuciones pertenecen a SQLite `:memory:`. **Sin escrituras en MariaDB**, sin modificación de usuarios reales, sin migraciones por aplicar derivadas de MV-028.

### Ejecución final y estado

| Comando ejecutado | Resultado |
|---|---|
| `vendor/bin/phpunit tests/Feature/MaintenanceServiceSimultaneityTest.php` | 6 pruebas, 104 aserciones, aprobadas (5,826 s) |
| `vendor/bin/phpunit tests/Feature/Models/MaintenanceServiceSupervisorTest.php tests/Feature/Models/MaintenanceServiceTest.php tests/Feature/MaintenanceServiceAuthorizationTest.php tests/Feature/MaintenanceServiceResourceTest.php` | 107 pruebas, 480 aserciones, aprobadas (21,363 s) |
| `vendor/bin/phpunit` | 226 pruebas, 1.297 aserciones, aprobadas (43,539 s) |
| `vendor/bin/pint --dirty --format agent` | Correcto |
| `php -l tests/Feature/MaintenanceServiceSimultaneityTest.php` | Sin errores de sintaxis |
| `git diff --check` | Sin errores |

Resultados finales: **cero fallos y errores; sin advertencias ni pruebas omitidas reportadas por PHPUnit**. Ejecuciones realizadas después del ajuste de snapshots y Pint. La suite completa incluye las seis pruebas nuevas y las regresiones; sus cantidades no deben sumarse como pruebas diferentes.

Estado: **MV-028 terminado verificado en SQLite aislada con HTTP/Livewire**. No se inició MV-029. Sin commit ni push.

Commit propuesto: `test: verificar escenarios simultaneos entre plantas MV-028`.

## MV-029 — Periodos de Servicio modelados e implementados — 2026-11-10

Solicitud: «KP GROUP — MV-029 — Modelar periodos de servicio». Responsable funcional: usuario responsable del proyecto. Implementación: Codex. Estado: **Terminado verificado en SQLite aislada; migración pendiente de aplicación en MariaDB**. No se inició MV-030.

### Inspección y decisiones

- Inicio en `main`, HEAD `37970eb72dea42c0bb79e0770f7fbb3b468c934f`, commit de MV-028 y árbol limpio. El estado documentado de MV-028, su archivo de pruebas y su commit estaban presentes; sus seis casos volvieron a ejecutarse en la suite completa. No se presume publicación remota.
- Revisados instrucciones, planificación/índice Gantt, reglas, arquitectura, datos, decisiones y estado; modelos, relaciones, factories, transiciones MV-024, asignaciones MV-026 y autorización MV-027. Leídas las secciones pertinentes de v1.1 (corte, tabla maintenance_periods, relaciones, estados), reglas originales RN-003/014 y RC-013/022/030/032, y decisión quincenal del 04/11.
- PHP 8.3.30, Composer 2.10.3, Laravel 13.38.0, Filament 5.10.3, Spatie Permission 8.3.2 y Boost 2.10.3 verificados. MCP disponible y configuración con caché array. Boost inspeccionó el esquema MariaDB en lectura: había Servicios/asignaciones, no tabla de Periodos. Documentación oficial consultada para FKs y validaciones Laravel.
- Antes de crear la migración se presentó la definición y la separación de Servicio/asignación/Periodo. El responsable confirmó expresamente: fin ≥ inicio con un día permitido para no quincenales; duración/anclaje/continuidad quincenal se validarán al abrir en MV-030. Registrado en decisiones-tecnicas; no cambia la regla de 15 días inclusivos.

### Implementación y archivos

Creados:

- `database/migrations/2026_11_11_002315_create_maintenance_periods_table.php`.
- `app/Models/MaintenancePeriod.php`.
- `app/MaintenancePeriodStatus.php`.
- `database/factories/MaintenancePeriodFactory.php`.
- `tests/Feature/Models/MaintenancePeriodTest.php`.

Modificados: `app/Models/MaintenanceService.php` (relación periods) y documentación existente `docs/modelo-datos.md`, `docs/reglas-negocio.md`, `docs/decisiones-tecnicas.md`, `docs/arquitectura.md`, `docs/estado-proyecto.md`.

Se eligieron los nombres documentados `maintenance_periods`/`MaintenancePeriod` frente a los candidatos de la solicitud. Es un corte de un Servicio, sin pertenencia a un Supervisor. La tabla contiene ID, Servicio, inicio/fin obligatorios, estado requerido (cinco valores documentados), creador requerido, tres hitos temporales opcionales y timestamps convencionales. No se añadieron folio, número, observaciones, active o relaciones futuras. Estado Open en la factory no es un default de BD ni ejecuta apertura.

FKs `mp_service_fk`/`mp_creator_fk` a Servicios/usuarios con borrado restrictivo. Validación Eloquent de requeridos, existencia, fechas, fin ≥ inicio y enum; casts date/datetime. `deleting` bloquea eliminación del Periodo. Modelo tiene `service()`/`creator()`; Servicio tiene `periods()`. No se genera/cierra/recalcula nada al cambiar Servicio o asignaciones. No hay rutas, interfaz, Policy nueva ni cambios en permisos; exposición futura debe autorizar Servicio padre y permiso de acción.

### Pruebas y evidencia

| Verificación ejecutada | Resultado |
|---|---|
| `vendor/bin/phpunit tests/Feature/Models/MaintenancePeriodTest.php` | **35 pruebas, 105 aserciones, aprobadas**, 1,873 s |
| `vendor/bin/phpunit` | **261 pruebas, 1.402 aserciones, aprobadas**, 45,277 s; incluye MV-026/MV-027/MV-028 |
| `vendor/bin/pint --dirty --format agent` | Correcto, sin correcciones necesarias |
| `php -l` en los seis archivos PHP creados/modificados | Sin errores |
| `git diff --check` | Sin errores |

Cero fallos/errores; sin advertencias ni pruebas omitidas reportadas por PHPUnit. Suite completa después de Pint. `DatabaseTestCase` comprobó antes de migrar la configuración y conexión efectivas testing/sqlite/:memory:, sin DB_URL, PDO SQLite, archivo vacío y FKs activas; no se modificó este guard de aislamiento ni phpunit.xml. Factories, seeders y migraciones ejecutados únicamente en esa BD de pruebas.

Cobertura específica: creación válida, relaciones, varios Periodos por Servicio; Periodos simultáneos en distintas Plantas del mismo Cliente y de otro Cliente; fechas/casts/timestamps; fin requerido, mismo día no quincenal, fin anterior rechazado también al corregir; estados documentados e hitos explícitos sin automatismos; Servicio/creador inexistentes; NOT NULL/FKs mediante SQL directo; rechazo físico de borrar Servicio/creador referenciado; bloqueo Eloquent del borrado de Periodo; ausencia de asignaciones automáticas o cambio del estado del Servicio; rotación/desactivación de Supervisor y finalización de Servicio sin modificar el Periodo. Crear un Periodo siendo su creador no concede acceso al Servicio sin asignación vigente.

No se agregaron pruebas que conviertan en reglas los solapamientos, huecos, contención, cortes parciales o correcciones históricas pendientes. La validación quincenal aprobada se implementará y probará en MV-030 conforme a la aclaración actual, no mediante un generador o apertura incorporados a MV-029.

### Garantías, límites y pendientes

- FKs/NOT NULL/PK son físicos. Orden de fechas y dominio de estado se validan en Eloquent: sin CHECKs ni triggers; SQL directo, escrituras masivas o eventos omitidos pueden eludirlos. El callback deleting no impide borrar directamente la fila del Periodo. Las FKs restringen borrar padres, no hijos.
- Un periodo Open tiene fecha final obligatoria; los tres hitos son nullable. El modelo almacena estados/hitos, no valida ni ejecuta aún el flujo de apertura/envío/aprobación/cierre RC-030.
- Pendientes: solapamientos/duplicados, huecos/continuidad general, rango del Servicio, último parcial, cortes semanales/mensuales, none, cambios de periodicidad, correcciones/inmutabilidad y condiciones de apertura según Servicio/infraestructura. Ninguna ausencia de restricción se presenta como permiso funcional.
- Sin pruebas contra MariaDB ni navegador real. SQLite no sustituye validación del motor sobre longitudes, índices o concurrencia. La factory está destinada a pruebas; no se ejecutó sobre datos reales. No se implementaron inventarios/arrastres, actividades, hallazgos, reportes, folios, notificaciones o integraciones.

### Inspección propuesta para MariaDB — NO ejecutada

Conexión predeterminada `mariadb` comprobada mediante `php artisan config:show database.default`; la consulta de esquema fue de lectura. No se ejecutó migrate, seeder, factory ni escritura alguna sobre MariaDB. La nueva tabla **queda pendiente de aplicación**.

Comandos para revisar el registro y SQL de esta migración, sin aplicarla:

```bash
CACHE_STORE=array php artisan migrate:status --database=mariadb --path=database/migrations/2026_11_11_002315_create_maintenance_periods_table.php --no-interaction
CACHE_STORE=array php artisan migrate --database=mariadb --path=database/migrations/2026_11_11_002315_create_maintenance_periods_table.php --pretend --no-interaction
```

Se verificaron las opciones con `migrate --help` y `migrate:status --help`; los dos comandos anteriores solo se proponen. El repositorio de migraciones MariaDB ya existe según inspecciones previas. No quitar `--pretend` como parte de esta actividad. El `down()` elimina la tabla y sus filas: está definido conforme al patrón de migraciones, pero un rollback sobre datos sería destructivo y no se ejecutó.

Sin commit ni push. Commit propuesto: `feat: modelar periodos de servicio MV-029`.

## MV-030 — apertura y cierre base de Periodos — 2026-11-11

**Estado: Terminado verificado en el alcance aprobado; pendiente de revisión/commit del responsable.** Base inspeccionada: `main`, HEAD `40a828f204ae5d14ce2e9c00c3e9e2a3443ee589`, árbol limpio antes de esta tarea. Solicitud MV-030 y aclaraciones expresas de apertura/cierre recibidas en conversación. Sin commit ni push ejecutados.

**Resultado funcional.** `MaintenancePeriodLifecycle` abre periodos con permiso de gestión, acceso al Servicio, Servicio/Cliente activos, fechas válidas dentro de vigencia y sin solapamientos inclusivos. Creador y estado inicial se fijan en servidor; no hay asignación automática. Weekly/monthly/none admiten fechas manuales, un día y huecos. Biweekly exige 15 días inclusivos anclados al inicio del Servicio, continuidad y límite final; no habilita el último parcial. Cierre solo Approved → Closed, permiso y acceso al Servicio; admite Servicio terminal/Cliente inactivo según excepción confirmada. Conserva aprobación e histórico y rechaza repetición sin cambiar el primer cierre.

Transacciones y bloqueo de fila del Servicio serializan operaciones competidoras. Planta/Cliente usan locks compartidos en apertura; cierre bloquea luego el Periodo. El modelo protege escrituras sobre Closed consultando el estado persistido bajo lock, también frente a un objeto desactualizado. Sin bloqueo global entre Servicios. La frontera debe invocarse de forma autónoma; una transacción externa MariaDB solo se admite con aislamiento de sesión READ COMMITTED, establecido antes de comenzar y sin override por transacción. Esta restricción evita reutilizar instantáneas REPEATABLE READ antiguas; no se altera el aislamiento de la aplicación.

**Archivos:** creados `app/MaintenancePeriodLifecycle.php`, `app/Policies/MaintenancePeriodPolicy.php`, `tests/Feature/MaintenancePeriodLifecycleTest.php`, `tests/Feature/MaintenancePeriodConcurrencyTest.php`, `tests/MariaDbTestCase.php`; modificado `app/Models/MaintenancePeriod.php`. Actualizados estado-proyecto, decisiones-tecnicas, reglas-negocio, arquitectura y modelo-datos. Ninguna migración, dependencia, permiso, ruta, interfaz Filament ni módulo futuro añadido.

| Verificación ejecutada | Resultado final |
|---|---|
| `vendor/bin/phpunit tests/Feature/MaintenancePeriodLifecycleTest.php tests/Feature/Models/MaintenancePeriodTest.php` | **85 pruebas, 290 aserciones**, aprobadas; 11,941 s. MV-030: 50 pruebas/185 aserciones; regresión MV-029: 35/105 |
| `vendor/bin/phpunit` | **311 aprobadas, 1.587 aserciones**, 55,930 s; 319 descubiertas, **8 omitidas** por requerir opt-in MariaDB |
| `MV030_MARIADB_SOCKET=/tmp/mv030-mariadb-zGlxQv/mysql.sock vendor/bin/phpunit tests/Feature/MaintenancePeriodConcurrencyTest.php` | **8 pruebas, 40 aserciones**, aprobadas; 6,953 s, driver nativo MariaDB; también pasó la ejecución con driver MySQL sobre el mismo motor |
| `vendor/bin/pint --dirty --format agent` | Aprobado; formato final verificado |
| `php -l` en los seis archivos PHP creados/modificados | Sin errores |
| `git diff --check` | Sin errores |

**Aislamiento SQLite:** guard original `DatabaseTestCase` y phpunit.xml intactos; configuración y PDO SQLite `:memory:` con FKs comprobados antes de migraciones. La suite completa incluye las regresiones anteriores, sin fallos/errores. Las ocho omisiones normales son exclusivamente los casos MariaDB que sí se ejecutaron por separado; no se contabilizan como evidencia de concurrencia SQLite.

**Evidencia MariaDB:** instancia desechable **10.11.14**, datadir `/tmp/mv030-mariadb-zGlxQv/data`, socket en ese mismo directorio, `@@skip_networking=1`, base exclusiva `mv030_test`. No se usó la conexión operativa. `MariaDbTestCase` exige testing, ruta temporal sin enlaces, datadir exacto, nombre de BD y servidor MariaDB sin red antes de ejecutar `migrate`; no ejecuta migrate:fresh ni borra el esquema. Todos los fixtures/roles migrados pertenecen únicamente a esta instancia aislada. Arranque/conexión requirieron escalación del sandbox para el socket local, autorizada durante la tarea.

Los procesos PHP independientes comprobaron esperas reales mediante INNODB_LOCK_WAITS/INNODB_TRX antes de liberar la transacción competidora: apertura duplicada y solapada rechazadas tras commit; apertura permitida tras rollback; rechazo tras finalizar el Servicio durante la espera; doble cierre conserva timestamp; actualización desactualizada no sobrescribe cierre. Otro Servicio de la **misma Planta/Cliente** confirmó su apertura antes del commit del primero. La octava prueba rechaza una transacción externa con instantánea REPEATABLE READ. Los procesos competidores usan el aislamiento predeterminado del servidor; las transacciones externas del coordinador usan READ COMMITTED conforme al contrato. El sondeo de las tablas de diagnóstico usa intervalos de 200 ms para permitir renovar su caché interna; el resultado exige observar el lock, no solo esperar un tiempo.

Reproducción: provisionar una instancia desechable con `mariadb-install-db --no-defaults --datadir=<directorio>/data --auth-root-authentication-method=normal --skip-test-db`, iniciar `mariadbd --no-defaults` con datadir/socket/pid/log dentro de un directorio privado `/tmp/mv030-mariadb-<sufijo alfanumérico>` y `--skip-networking`; crear solo `mv030_test` mediante ese socket. Ejecutar el comando de PHPUnit anterior sustituyendo el directorio. La cuenta root sin contraseña solo pertenece a ese servidor temporal sin red y con directorio privado; no son credenciales de la aplicación. Apagar al finalizar usando ese mismo socket. Sin variable opt-in, las pruebas se omiten y no intentan conectarse al servidor operativo.

**Límites y pendientes:** último corte parcial, reapertura/correcciones históricas, cambios de frecuencia/anclaje y automatización no implementados; están documentados como pendientes, sin bloquear las operaciones acotadas aprobadas. SQL directo/Query Builder y actualizaciones masivas pueden omitir las reglas del modelo; las futuras interfaces deben usar la frontera de aplicación con usuario autenticado. No se probaron ni desarrollaron captura, evidencias, aprobación funcional, inventario, PDF o envíos. No hubo instalaciones ni migraciones/escrituras sobre datos operativos, ni cambios al Gantt.

La instancia temporal se apagó al terminar mediante su propio socket; el log confirmó `Shutdown complete`. Se conservan los artefactos de diagnóstico en `/tmp`, sin borrar datos ni directorios del proyecto.

Propuesta de commit: `feat(periods): implement controlled opening and base closure (MV-030)`.

## MV-031 — categorías de actividad — 2026-11-11

**Estado: Terminado verificado en el alcance aprobado; pendiente de revisión/commit del responsable.** La decisión funcional recibida el 2026-11-11 limita la administración global a Administrador y Jefe de supervisores; Supervisor solo consulta categorías activas. Se agregaron permisos específicos `maintenance.activity-category.view/create/update`, sin modificar los permisos existentes de captura de actividades.

Implementados `MaintenanceActivityCategory`, migración `maintenance_activity_categories`, factory, Policy y Resource Filament con alta, edición, activación/desactivación, filtros y orden. El modelo valida nombre obligatorio de 100 caracteres, recorta espacios exteriores, descripción opcional, orden entero no negativo, estado activo por defecto y rechazo de eliminación física. La base impone unicidad global del nombre. No hay relaciones con Servicios, Periodos, programas ni actividades ejecutadas: cada futuro Servicio podrá planificar sus actividades independientemente usando este catálogo.

Prueba específica: `tests/Feature/MaintenanceActivityCategoryTest.php` cubre 9 pruebas y 48 aserciones, incluyendo roles, permisos directos, consultas activas, operaciones Filament, acceso directo a rutas, duplicados físicos y regresión de permisos. No se ejecutaron migraciones contra MariaDB operativa. Se conserva como pendiente la creación de tipos/subopciones, unidad, ubicación, comportamiento de inventario y planificación por Servicio.

Archivos nuevos: modelo, migración, factory, Policy, Resource, esquemas, tablas, páginas y prueba. Modificados: `RolePermissionSeeder.php`, pruebas de autorización de catálogos y documentos de estado/reglas/arquitectura/modelo/decisiones. Suite completa: **320 pruebas aprobadas, 1.635 aserciones**, 8 omitidas por requerir el opt-in MariaDB aislado de MV-030; sin fallos ni errores. Pint, sintaxis PHP y `git diff --check` correctos. No se ejecutaron migraciones contra MariaDB operativa. Propuesta de commit: `feat(activities): implement activity categories catalog (MV-031)`.

## MV-032 — conceptos, subopciones y unidades — 2026-11-11

**Estado: Terminado verificado en el alcance aprobado; pendiente de revisión/commit del responsable.** Se implementaron los catálogos globales `MaintenanceActivityConcept`, `MaintenanceActivitySuboption` y `MaintenanceUnit`, con migraciones, factories, relaciones, validaciones, scopes activos ordenados, Policies y Resources Filament. Conceptos pertenecen a categorías; subopciones pertenecen a conceptos; unidades permanecen independientes por decisión pendiente de relación con planificación. No se crean actividades ni programas por Servicio.

Administrador y Jefe de supervisores administran los tres catálogos; Supervisor solo consulta la cadena activa. Se agregaron nueve permisos específicos (`maintenance.activity-concept.*`, `maintenance.activity-suboption.*`, `maintenance.unit.*`) sin modificar permisos de captura. Se rechazan eliminaciones físicas y se conservan referencias históricas. No se ejecutaron migraciones contra MariaDB operativa.

Pruebas específicas ejecutadas: **12 pruebas, 55 aserciones** en `MaintenanceActivityCatalogTest`; **45 pruebas, 335 aserciones** en el bloque combinado de MV-032, MV-031 y regresión de permisos. Suite completa: **332 pruebas aprobadas, 1.690 aserciones**, 8 omitidas por requerir el opt-in MariaDB aislado de MV-030; sin fallos ni errores. Pint, sintaxis PHP y `git diff --check` correctos. Pendientes funcionales: unidad predeterminada/múltiple por concepto, códigos, ubicación, comportamiento de inventario, subopciones adicionales y planificación por Servicio. No se ejecutaron migraciones contra MariaDB operativa. Propuesta de commit: `feat(activities): implement concepts suboptions and units (MV-032)`.

## MV-032-A — códigos oficiales y unidades predeterminadas — 2026-11-12

**Estado: Terminado verificado; pendiente de revisión/commit del responsable.** Se añadió una migración incremental a `maintenance_activity_concepts`, sin modificar MV-032: `code` nullable `VARCHAR(30)`, `maintenance_unit_id` nullable, FK restrictiva e índice de búsqueda no único. El modelo, factory y Resource de conceptos ahora admiten código normalizado como texto y unidad predeterminada opcional; la tabla muestra y busca ambos datos con carga anticipada.

Las nuevas asignaciones solo admiten unidades activas tanto en el formulario como en el modelo. Una unidad que se desactiva después de estar vinculada permanece como referencia histórica y no puede eliminarse. No se agregaron permisos ni se alteró la Policy: Administrador y Jefe siguen administrando, Supervisor conserva solo consulta y no puede modificar códigos ni unidades.

No se halló `Formatos para Servicios - 2026.xlsx` en el repositorio; por ello no se importaron datos de ejemplo ni se impuso una restricción UNIQUE para código. Permanece pendiente confirmar desde el catálogo oficial si el código es global, por categoría o por otro contexto. No se ejecutaron migraciones en MariaDB operativa.

Pruebas específicas: **19 pruebas, 74 aserciones**, aprobadas entre `MaintenanceActivityConceptEnhancementTest` y `MaintenanceActivityCatalogTest`. Suite completa: **339 pruebas aprobadas, 1.709 aserciones**, con 8 omitidas exclusivamente por el opt-in de MariaDB aislado de MV-030. Pint, sintaxis PHP y `git diff --check` pasaron. La migración incremental queda pendiente de aplicar en cualquier entorno, incluida MariaDB operativa; no se ejecutó `migrate`, `migrate:fresh`, `db:wipe`, seeder, commit ni push.

## MV-033 — pantallas de catálogo de actividades — 2026-11-12

**Estado: Terminado verificado; pendiente de revisión/commit del responsable.** La auditoría comprobó que MV-031, MV-032 y MV-032-A ya proporcionaban los cuatro Resources nativos de Filament: categorías, conceptos, subopciones y unidades. Todos estaban en el grupo de navegación `Servicios`, con formularios, tablas, búsquedas, filtros de estado, acciones de activar/desactivar confirmadas, Policies y protección contra eliminación física. Se conserva esa navegación para evitar un menú duplicado o una reorganización sin necesidad funcional.

La única diferencia encontrada fue que la lista de subopciones mostraba la categoría relacionada, pero no permitía filtrarla. Se agregó un filtro de categoría que opera mediante la relación `concept`; no se añade una columna ni se persiste una relación auxiliar. El query del Resource continúa precargando `concept.category`, por lo que las columnas de categoría y concepto no introducen consultas N+1. No cambian migraciones, modelos, permisos, Policies, reglas de negocio, modelo de datos, planificación, inventario ni actividades ejecutadas.

Pruebas específicas de la interfaz y regresiones del catálogo: **29 pruebas, 126 aserciones**, aprobadas. Suite completa: **340 pruebas aprobadas, 1.713 aserciones**, con 8 omisiones exclusivas del opt-in de MariaDB aislado de MV-030. Pint, sintaxis PHP, rutas de los cuatro Resources y `git diff --check` fueron correctos. No se ejecutaron migraciones ni escrituras sobre MariaDB operativa, commit o push.

### Revisión funcional posterior — 2026-11-12

La revisión confirmó que las cuatro páginas `ListRecords` ya declaraban `CreateAction::make()` y que las rutas index/create/edit están registradas. No hubo corrección de Policy, permiso ni Resource: la visibilidad del botón depende de `create` en la Policy respectiva, que exige tanto el rol Administrador/Jefe de supervisores como el permiso específico del catálogo. La lectura de la matriz de roles en MariaDB confirmó que los dos roles tienen los ocho permisos de alta/edición correspondientes; solo existe una cuenta asignada a Administrador y las categorías operativas están vacías.

Se amplió `MaintenanceActivityCatalogInterfaceTest` para demostrar en SQLite aislada que Administrador y Jefe ven la acción Crear, cargan las páginas de alta/edición y guardan/actualizan los cuatro catálogos; Supervisor no ve la acción y recibe 403 en páginas de alta/edición. La prueba de formularios también verifica código textual `01.010`, unidad predeterminada, subopción vinculada y notificaciones de creación. El servidor local no tenía un proceso escuchando en `127.0.0.1:8000` durante la auditoría, por lo que no fue posible reproducir ni declarar validada la sesión y visualización manual reportada. Requiere comprobación posterior en un navegador con la cuenta Administrador activa; no se modificaron datos reales, migraciones, permisos ni Policies.

## MV-034 — programa de trabajo por Servicio — 2026-11-17

**Estado: base implementada y verificada mediante pruebas automatizadas; pendiente
la validación manual en Filament/MariaDB.**
No se declara MV-034 completamente terminada por el resultado de tests.

### Diagnóstico y alcance

Inicio en HEAD `c42d97b` (MV-018); único archivo pendiente previo:
`config/livewire.php`, conservado sin cambios. PHP 8.3.30, Composer 2.10.3,
Laravel 13.38.0, Filament 5.10.3, Spatie Permission 8.3.2 y Boost 2.10.3
verificados. Se inspeccionaron modelos Core/Servicios/Periodos/catálogos, sus
Policies, factories, Resources y pruebas; esquema MariaDB por Boost solo en
lectura: no había tablas con nombre `program`.

Contrastados PLANS, dominio y secciones pertinentes de arquitectura, modelo,
reglas, decisiones, plan y estado; v1.1 y PDF de reglas para programa/ejecución,
ubicaciones, auditoría y estados. RC-005 proponía programa por Periodo; la solicitud
actual autoriza expresamente la base general por Servicio y posponer distribución.
No se encontró el XLSX de formatos oficiales mencionado en MV-032-A.

Se reutilizan Servicios, catálogos globales y autorización MV-027. Se eligieron
partidas directas al Servicio sin encabezado vacío ni Resource global adicional.
Hay dos permisos nuevos: `maintenance.program.view/manage`; el seeder los asigna
según matriz. No se ejecutó ese seeder sobre datos reales.

### Comportamiento y uso

1. En Servicios, abrir la consulta o edición de un Servicio autorizado.
2. En **Programa de trabajo**, usar **Añadir partida** si la Policy permite gestión.
3. Elegir concepto; se sugiere su unidad predeterminada activa y se filtran las
   subopciones. La unidad es obligatoria y seleccionable, sin conversiones.
4. Capturar cantidad positiva (dos decimales), una ubicación opcional de la Planta,
   orden y observaciones. Sin ubicación se muestra **Por definir**.
5. Guardar; usar **Editar partida** para correcciones permitidas y cambiar Orden.
   La tabla busca código/concepto y permite invertir orden desde su columna.

Cada Servicio conserva partidas independientes, incluso reutilizando conceptos.
Se valida cantidad, unidad, pertenencia de subopción y Planta de infraestructura;
no se aceptan nuevas referencias inactivas. Se conservan referencias previas y
etiquetas de concepto/subopción/unidad frente a renombres. Servicio y creador no
pueden reasignarse; ID de partida se resuelve dentro del Servicio en servidor.
La aplicación no ofrece eliminación física ni ejecuta movimientos/actividades.

| Rol | Consulta | Creación/edición |
|---|---|---|
| Administrador | Servicios autorizados + program.view | program.manage y precondiciones de Servicio/Cliente |
| Jefe de supervisores | Igual | Igual |
| Supervisor | Solo asignaciones vigentes + program.view | Denegada, incluso si recibe manage |

Aclaración aprobada por el responsable el 17-11-2026: **crear y editar programa
en Servicios Planeados y Activos, siempre con Cliente activo**. Terminados,
Cancelados y Cliente inactivo solo admiten consulta autorizada. La excepción es
exclusiva de planificación: no cambia `acceptsNewOperations()` ni MV-030.

### Archivos de MV-034

Nuevos:

- `database/migrations/2026_11_17_232509_create_maintenance_work_program_items_table.php`.
- `database/factories/MaintenanceWorkProgramItemFactory.php`.
- `app/Models/MaintenanceWorkProgramItem.php`.
- `app/MaintenanceWorkProgram.php`.
- `app/Policies/MaintenanceWorkProgramItemPolicy.php`.
- `app/Filament/Resources/MaintenanceServices/RelationManagers/WorkProgramItemsRelationManager.php`.
- `tests/Feature/MaintenanceWorkProgramTest.php`.

Modificados:

- `app/Models/MaintenanceService.php` (relación).
- `app/Filament/Resources/MaintenanceServices/MaintenanceServiceResource.php` (registro del manager).
- `database/seeders/RolePermissionSeeder.php` (dos permisos, sin alterar captura del Supervisor).
- `tests/Feature/CatalogAuthorizationAndResourcesTest.php` y
  `tests/Feature/TrackCatalogAuthorizationAndResourcesTest.php` (conteos actualizados:
  47 permisos, 47 Administrador/Jefe, 20 Supervisor).
- `docs/modelo-datos.md`, `docs/arquitectura.md`, `docs/decisiones-tecnicas.md` y este archivo.

### Validación y límites

Tests SQLite en memoria mediante `DatabaseTestCase`: comprueba configuración,
PDO efectivo, base sin archivo y FKs activas **antes** de refrescar esquema.
Cobertura: roles, asignaciones revocadas, permisos revocados con modal abierto,
IDs manipulados, cantidades, ubicaciones, referencias inactivas, etiquetas,
independencia, periodicidades, ausencia de escrituras a otros módulos, formularios,
notificaciones, búsqueda, ordenación y escape HTML.

- MV-034 antes de la aclaración Planeado: **33 pruebas aprobadas, 165 aserciones**.
- Tras la aprobación Planeado/Activo: bloque de programa y ciclo de Periodos
  **86 pruebas aprobadas, 400 aserciones**; incluye creación/edición Filament por
  ambos roles en ambos estados y bloqueo con Cliente inactivo. También verifica
  que planificar no habilita otras operaciones del Servicio Planeado.
- Bloque previo con regresión de catálogos/permisos: **56 pruebas, 393 aserciones**,
  antes de añadir el caso final de ordenación/búsqueda.
- Suite completa final (`php artisan test`): **403 casos, 395 aprobados,
  8 omitidos, 2.158 aserciones**, sin fallos (74,498 segundos).
- `vendor/bin/pint --dirty --format agent` y `vendor/bin/pint --test --dirty`: correctos.
- `vendor/bin/pint --test` global: falla solo por formato preexistente en
  `bootstrap/providers.php` (`fully_qualified_strict_types`, `single_line_after_imports`),
  archivo ajeno al alcance y sin cambios.
- Sintaxis PHP de nuevos/modificados y `git diff --check`: correctos.

### Aplicación posterior y comprobación manual

No se ejecutaron migraciones ni seeders sobre MariaDB operativa, pruebas
operativas, cambios en GCS, commits ni push. La nueva tabla y permisos deben
aplicarse con autorización antes de usar la interfaz real. Tras revisar conexión,
respaldo y migraciones pendientes, el comando específico propuesto (no ejecutado) es:

```bash
php artisan migrate --path=database/migrations/2026_11_17_232509_create_maintenance_work_program_items_table.php
```

La actualización de permisos también requiere autorización: revisar
`RolePermissionSeeder` antes de ejecutarlo porque `syncPermissions` sincroniza
la matriz completa, no solo añade los dos nuevos permisos. Su ejecución aislada
sí quedó cubierta por pruebas.

Pendiente verificar visualmente con Administrador/Jefe/Supervisor en navegador:
entrada desde Servicios, modal de alta y edición, selectores, mensajes, orden,
consulta tras recarga y rechazo de acceso ajeno. SQLite no acredita locks InnoDB,
concurrencia ni restricciones específicas MariaDB; las 8 pruebas opt-in de MV-030
se omiten sin instancia aislada. No se solicitó ni ejecutó una instancia adicional.

Pendientes funcionales: distribución temporal/periodos,
matriz de ubicación y trabajo general de Planta, congelación/versionado y vínculo
futuro de múltiples ejecuciones por partida. No se anticipa aprobación ni captura.

Commit sugerido, **no ejecutado**:
`feat(services): implement work programs per service (MV-034)`.

## MV-035 — captura de actividades programadas — 2026-11-19

**Estado: interfaz corregida y verificada automáticamente; pendiente de
comprobación visual y de una captura real autorizada en MariaDB.** No se declara
terminada mientras falte esa evidencia.

### Diagnóstico y corrección

`WorkProgramItemsRelationManager` ya estaba registrado en
`MaintenanceServiceResource` y se renderiza en las páginas de consulta y edición
del Servicio. No era un Resource independiente ni una entrada de navegación. La
causa de que no se localizara la captura fue de descubribilidad: el RelationManager
no tenía una clave de relación ni una acción visible desde el listado o el
encabezado del Servicio.

Se conservó el RelationManager, formulario, servicio transaccional, modelo, Policy,
catálogos y tabla de MV-034. Se registró la relación con la clave `programa` y se
agregó la acción **Programa de trabajo** en el listado, consulta y edición de cada
Servicio. La acción abre la consulta del Servicio con `?relation=programa`; su
visibilidad comprueba `maintenance.program.view` sin ejecutar una Policy por cada
fila. La ruta y el RelationManager vuelven a comprobar la Policy y el alcance por
Servicio, por lo que un ID directo ajeno sigue denegado.

Acceso manual: en **Servicios de mantenimiento**, usar **Programa de trabajo** en
la fila del Servicio, o abrir **Consultar Servicio** y pulsar la acción homónima
del encabezado. En la pantalla aparece el listado y, para Administrador/Jefe con
Servicio Planeado o Activo y Cliente activo, **Añadir partida**. El formulario
reutiliza concepto, subopción compatible, unidad, cantidad, ubicación de la Planta,
orden y observaciones; guarda mediante `MaintenanceWorkProgram` y puede editar la
partida. Supervisor autorizado solo consulta.

### Evidencia y límites

Con Boost en modo solo lectura se verificó MariaDB: existe
`maintenance_work_program_items` con FKs, campos históricos y el índice por
Servicio/orden; los permisos se asignaron a Administrador y Jefe (consulta y
gestión) y a Supervisor (solo consulta). Al momento de la revisión había cero
partidas y siete conceptos activos. No se crearon usuarios, Servicios ni partidas
reales, ni se ejecutaron migraciones, seeders, commits o push.

Las pruebas aisladas SQLite cubren enlace desde lista/consulta/edición, acceso
directo, Administrador/Jefe en Servicios Activos y Planeados, consulta limitada del
Supervisor, creación, edición, persistencia, filtros de catálogo y ubicación,
independencia entre Servicios, estados terminales/Cliente inactivo y ausencia de
actividades ejecutadas o inventario. Resultados:

- `MaintenanceWorkProgramTest`: **41 pruebas, 293 aserciones**, aprobadas.
- Bloque de programa y autorización de Servicios: **69 pruebas, 440 aserciones**,
  aprobado.
- Suite completa: **411 casos, 403 aprobados, 8 omitidos, 2,286 aserciones**,
  sin fallos.
- `vendor/bin/pint --dirty --format agent` y `git diff --check`: correctos.

Resta abrir la interfaz en un navegador con una cuenta Administrador/Jefe, usar un
Servicio real adecuado y confirmar una alta y recarga en MariaDB. Esa operación no
se ejecutó para no modificar datos operativos durante la auditoría; hasta entonces
no hay validación visual ni captura real que permita cerrar MV-035.

## MV-036 — estados y reprogramación del programa — 2026-11-23

**Estado: implementación en validación técnica; pendiente de comprobación manual
en Filament/MariaDB.** Se añaden encabezado, revisiones, eventos inmutables y
cancelación lógica sin modificar Servicio, MV-030, actividades, inventario o reportes.
Borrador permite captura; activar crea revisión inicial; Activo exige motivo para
cambios sustanciales; Completado solo consulta.
## MV-037 — muestra temprana PDF institucional — 2026-11-23

**Estado: implementación técnica y muestra visual verificadas; pendiente de revisión
institucional del responsable.** Se agregó `barryvdh/laravel-dompdf` 3.1.2 (Dompdf
3.1.6) tras una simulación Composer sin conflictos. La salida carta horizontal está
en **Servicios de mantenimiento → Consultar Servicio → Descargar muestra PDF**.
La ruta reautoriza la Policy y `maintenance.program.view`; Supervisor conserva el
límite de asignación vigente.

La muestra usa datos del Servicio/Cliente/Planta/Programa, partidas ordenadas,
cancelaciones e historial si existe. No escribe, genera folio, registra eventos ni
almacena archivos en GCS. El layout Blade común tiene cuadrícula, barras grises,
tablas azul marino, pie/paginación y espacio de logotipo.

`MaintenanceWorkProgramSamplePdfTest`: **6 pruebas, 40 aserciones aprobadas** en
SQLite aislada; cubre PDF, datos, estados, autorización, acción Filament, ausencia
de escrituras y multipágina. Se generó e inspeccionó visualmente una muestra
temporal en carta horizontal. No se ejecutaron migraciones, seeders ni cambios sobre
MariaDB operativa, GCS, commit o push. Pendiente: revisión responsable y logo
autorizado.

Commit sugerido, **no ejecutado**: `feat(reports): implementar muestra PDF institucional (MV-037)`.
## MV-039 — diseño del registro operativo de actividad — 2026-11-23

**Estado: diseño técnico preparado; pendiente de revisión funcional.** Se auditó
el modelo actual y se confirmó que no existen tablas ni interfaces de actividades
ejecutadas o evidencias. Se creó `docs/diseno-registro-operativo-mv039.md`, que
separa programa y ejecución, compara registros fechados independientes frente a
una actividad principal con avances diarios y recomienda esta última alternativa
como propuesta técnica no aprobada. La propuesta conserva referencia, revisión y
snapshot de la partida programada sin modificarla, y asocia cada avance al
Periodo que lo contiene.

Permanecen pendientes de decisión operativa: ejecución multidiaria, no
programadas, sobre-ejecución, reprogramación tras iniciar trabajo, correcciones
históricas, ubicación obligatoria, actividades generales de Planta, estados y
evidencias. No se crearon migraciones, modelos, tablas, permisos, formularios ni
datos; no se ejecutaron operaciones sobre MariaDB, GCS, seeders, commit o push.

## MV-040 — migraciones y modelos de actividades — 2026-11-23

**Estado: implementado y verificado en SQLite; pendiente de validación MariaDB autorizada.** Se agregaron migraciones aditivas, modelos, factories y relaciones para actividades, avances y eventos inmutables. Las pruebas dirigidas aprobaron 4 pruebas y 14 aserciones; no se ejecutaron migraciones ni escrituras sobre MariaDB operativa, GCS, seeders, commit o push. La suite completa permanece por ejecutar y las reglas operativas pendientes de MV-039 no se consideran aprobadas.

### Validación MariaDB aislada — 2026-11-26

Se inicializó una instancia desechable MariaDB 10.11.14 bajo
`/tmp/mv040-mariadb-diagnostic`, con socket propio, `skip_networking=1` y la base
`mv040_isolated`; se confirmó explícitamente que no era
`kp_mantenimiento_vias`. Las migraciones completas ejecutaron, incluyendo las
tres de MV-040. `SHOW CREATE TABLE` confirmó FKs restrictivas, índices previstos,
`DECIMAL(12,2)` y columnas JSON validadas por MariaDB. Se revirtieron únicamente
esas tres migraciones con `--step=3`, desaparecieron sus tablas y registros de la
tabla `migrations`, y se reaplicaron correctamente.

Las garantías Partida–Servicio y Avance–Periodo–Servicio no son FKs compuestas;
se validan en los modelos y deberán revalidarse de forma transaccional al capturar.
Pruebas dirigidas: 4 pruebas, 14 aserciones aprobadas. Pint y `git diff --check`
aprobaron. No se ejecutó una operación sobre MariaDB operativa.

## AUD-002 — ajuste mínimo de periodicidad — 2026-11-27

**Estado: terminado y verificado en SQLite aislada.** Dirección aprobó sustituir la
flexibilidad manual de `weekly` y `monthly` de MV-030 para que los cortes agrupen
la captura diaria de forma continua. No se generaron Periodos automáticamente ni
se modificaron `none`, tablas, migraciones, permisos, inventario, reportes, folios
ni MV-040.

`MaintenancePeriodLifecycle` conserva la transacción y el bloqueo de Servicio. El
primer Periodo debe iniciar en el Servicio; semanal dura 7 días, quincenal 15 y
mensual llega al aniversario. Cada siguiente corte comienza al día siguiente del
anterior. Con fecha final, sólo el último puede ser parcial y debe terminar
exactamente en esa fecha. Sin fecha final sólo se aceptan ciclos completos. El
modelo y el formulario Filament rechazan Servicios semanales/quincenales nuevos
con una vigencia inicial menor a 7/15 días, sin revalidar cambios no relacionados
de Servicios históricos.

La regla mensual de anclas 29, 30 o 31 fue resuelta posteriormente por AUD-002-A.

Pruebas añadidas/actualizadas: ciclos completos y parciales final semanal y
quincenal, aniversario mensual, continuidad, huecos/solapamientos, vigencia,
Servicio abierto, independencia, preservación de cabecera de programa, `none` sin
cambio y rechazo de anclas mensuales ambiguas. Resultado dirigido:
`MaintenancePeriodLifecycleTest`, `MaintenanceServiceTest` y
`MaintenanceServiceResourceTest`: **125 pruebas, 510 aserciones**, aprobadas.
Regresión de alcance de Servicio: **28 pruebas, 147 aserciones**, aprobadas.
Suite completa: **430 aprobadas, 8 omitidas, 2,417 aserciones**, sin fallos.

No se ejecutaron migraciones, seeders, pruebas contra MariaDB operativa, cambios
de datos, GCS, commit ni push. Pendiente para captura diaria: mantener la futura
frontera transaccional de MV-041 para validar Servicio, Periodo, estado y actor
al persistir avances.

## AUD-002-A — aniversarios mensuales 29–31 — 2026-11-27

**Estado: terminado y verificado en SQLite aislada.** Se eliminó el rechazo que
AUD-002 aplicaba cuando el mes destino no contenía los días 29, 30 o 31. El
aniversario mensual se calcula siempre desde la fecha inicial original del
Servicio: usa ese mismo día cuando existe y, de lo contrario, el último día del
mes. Un ajuste de febrero no altera la referencia de marzo ni de meses
posteriores; el Periodo termina el día anterior al siguiente aniversario.

Las pruebas cubren inicios los días 29, 30 y 31, enero–febrero, febrero–marzo,
año bisiesto, recuperación del día ancla, Servicio sin fecha final, continuidad y
un último corte parcial que termina exactamente en la fecha final. Permanecen las
pruebas de compatibilidad de anclas 1–28 y de regresión semanal/quincenal.

No se cambiaron migraciones, tablas, datos históricos, Servicio, `none`, permisos,
programas, actividades, inventario, reportes, GCS ni MV-040; tampoco se ejecutaron
migraciones, seeders, pruebas contra MariaDB operativa, commit o push.

## MV-041 — captura de actividades — 2026-11-27

**Estado: implementación inicial en SQLite aislada.** En **Servicios → Actividades** se puede registrar una actividad desde una partida vigente del programa activo del Servicio. La partida precarga y congela concepto, subopción, unidad, ubicación, cantidad de referencia, revisión y snapshot; el operador sólo selecciona la partida, responsable y observaciones. El servidor reautoriza y conserva la actividad lógica separada de los avances diarios: no se abre Periodo ni se crea progreso.

Pendientes: captura diaria por Periodo (MV-044), actividades no programadas, reglas de sobre-ejecución/corrección/estados, evidencias e inventario. No se ejecutaron migraciones, seeders ni operaciones contra MariaDB operativa.

### Revisión funcional MV-041-R — 2026-11-27

Se confirmó una desviación: la interfaz actual crea sólo una actividad lógica `pending` desde una partida activa; no representa la jornada ni genera avance del Periodo. La decisión vigente separa Programa (guía consultable) de captura diaria (trabajo realmente realizado, programado o no). La siguiente corrección, en un único cambio acotado, deberá resolver el Periodo por fecha, validar que admita captura y guardar actividad/avance de forma transaccional. Siguen pendientes ubicación múltiple/general de Planta, material sin inventario, continuidad/duplicados, evidencia, sobre-ejecución, correcciones y estados; no se implementaron aquí.

### MV-041-FIX-A — captura diaria individual — 2026-11-27

La captura diaria crea exactamente una actividad lógica nueva, un avance y un evento por guardado; no agrupa ni reutiliza actividades aunque coincidan concepto, fecha, responsable o ubicación. Resuelve un Periodo abierto por fecha, conserva snapshots de partidas programadas y permite conceptos activos no programados. Se validan subopción compatible y una ubicación activa de la Planta. Las pruebas de captura actualizadas aprobaron 7 pruebas y 16 aserciones en SQLite aislada; faltan la integración Filament completa y la suite total verificable.

### MV-041-OPERATIVO — 2026-11-27

La captura informa de forma visible cuando la fecha no pertenece a un Periodo abierto; no abre Periodos automáticamente. El listado usa fecha y cantidad ejecutadas del avance, no fecha de creación ni cantidad planeada. El Supervisor accede por sus Servicios autorizados —el scope y la Policy existentes restringen la lista a asignaciones vigentes— y reutiliza el mismo formulario. No existe persistencia de evidencias aún; su vínculo se implementará en la actividad específica de evidencias.

### MV-041-S — interfaz operativa para Supervisores — 2026-11-27

**Estado: implementado y verificado en SQLite aislada.** El panel existente muestra
«Mis servicios» a Supervisores sin rol administrativo, limitado en servidor a sus
asignaciones vigentes sobre Servicios y Clientes activos. Desde cada Servicio puede
consultar el Programa sin editarlo y abrir la captura diaria; el formulario
reutiliza MV-041/MV-042, precarga partida/concepto/subopción/unidad/ubicación,
propone al actor como responsable y conserva fecha/responsable al guardar otra
captura. El historial presenta fecha, actividad, cantidad/unidad, Vía/Cambio,
Tramo, responsable y observaciones.

La prueba de integración Filament cubre navegación, aislamiento de Servicio ajeno,
URL contextual, precarga y guardado de una actividad con avance y evento.
No se crearon tablas, migraciones, modelos, paneles, permisos, rutas de escritura,
Periodos, inventario, evidencias ni reportes; tampoco se modificó el Gantt.

### FIX-MV-041-S — corrección de visibilidad — 2026-11-27

Se retiró el filtro visual que ocultaba al Supervisor Servicios `planned`,
terminados o con Cliente inactivo pese a una asignación vigente autorizada. La
consulta vuelve a reutilizar `visibleTo()` y conserva el historial; la captura no
se habilita por esta lectura, ya que la Policy de operación sigue exigiendo Servicio
y Cliente activos. `MaintenanceServiceSimultaneityTest` cubre los conjuntos
compartidos, filtros, vigencias y transiciones terminales que motivaron la
corrección. No se cambiaron datos, migraciones, permisos, Policies ni alcance.

## MV-042 — ubicación real en captura diaria — 2026-11-27

**Estado: implementado y verificado mediante pruebas dirigidas en SQLite aislada.** El formulario de Actividades incorpora «Ubicación del trabajo»: Vía o Cambio de vía. Toda actividad diaria debe asociarse obligatoriamente con una Vía y su Tramo, o con un Cambio de vía; no se permite la captura general ni sin ubicación. Vía filtra sus Tramos activos; Cambio sólo muestra los activos de la Planta del Servicio. El cambio de tipo limpia referencias incompatibles y la selección de una partida precarga su ubicación. Para un Tramo se persiste sólo el Tramo —su Vía se obtiene por la relación existente—, con lo que se conserva el límite de una ubicación estructurada.

La captura conserva fecha, cantidad y Periodo; el servidor exige Tramo con su Vía seleccionada o Cambio de vía, revalida pertenencia y estado activo de la Planta, y rechaza ubicaciones vacías, simultáneas o manipuladas de otra Vía/Planta. El listado muestra Fecha, concepto, cantidad/unidad, ubicación y responsable. Prueba dirigida `MaintenanceActivity`: 48 pruebas y 323 aserciones aprobadas. No hubo migraciones, tablas, datos operativos, inventario, evidencias, reportes, permisos, commit ni push.

## MV-003-A — administración de usuarios, roles y acceso operativo — 2026-11-27

**Estado: implementado y verificado en SQLite aislada.** Se agregó `Usuarios` al
panel único `/admin`, disponible sólo para Administrador mediante `UserPolicy`.
El Administrador crea o edita nombre, correo, rol y contraseña; los roles se
sincronizan exclusivamente con Spatie y sólo admite Administrador, Jefe de
supervisores o Supervisor. No hay editor de permisos, borrado de usuarios ni
desactivación visual. La degradación del último Administrador se bloquea y el
formulario no muestra la contraseña guardada.

En el Servicio, Administrador y Jefe autorizado encuentran «Supervisores
asignados» en la vista o edición. El RelationManager permite asignar un Supervisor
existente y definir inicio, fin opcional o `active=false` para terminar la
vigencia, sin borrar su histórico. Un Supervisor inicia sesión en `/admin` y ve
«Mis servicios» sólo cuando dispone de asignación vigente; la captura conserva su
autorización y precondiciones existentes.

Verificación nueva: `UserAdministrationTest` aprobó 4 pruebas y 34 aserciones.
La regresión dirigida de autorización, Resource de Servicios y captura aprobó 66
pruebas y 428 aserciones. No se ejecutaron migraciones, seeders operativos,
escrituras en MariaDB, commits ni push; no se requiere migración.

### MV-041-P — panel operativo independiente para Supervisores — 2026-11-30

**Estado: implementado y verificado en SQLite aislada.** Se creó el panel Filament
`/supervisor`: Supervisor entra sólo a ese panel; Administrador y Jefe de
supervisores permanecen en `/admin`. La separación se aplica también a URLs
directas mediante `canAccessPanel()`. El panel muestra «Mi jornada», «Mis
servicios activos» e «Historial de servicios», restringidos por las asignaciones
vigentes existentes. Desde un Servicio autorizado, el Supervisor consulta el
Programa en solo lectura, abre el mismo formulario de captura de MV-041/MV-042 y
consulta sus registros; no hay segunda lógica de guardado. Las actividades se
apilan como tarjetas en móvil.

Pruebas dirigidas de panel, autenticación, captura y Resource: **67 pruebas, 388
aserciones**, aprobadas en SQLite aislada. No se ejecutaron migraciones, seeders
operativos, escrituras en MariaDB, commit ni push. Pendiente únicamente la
comprobación visual manual en teléfono antes de despliegue.

### MV-043 — origen y motivo de desviación — 2026-11-30

**Estado: implementado y verificado en SQLite aislada.** La captura deriva el
origen en servidor: una partida del Programa genera una actividad Programada y
una captura sin partida genera una No programada. Ésta última se permite sólo con
un motivo de desviación no vacío, que se recorta y persiste en
`deviation_reason`; la selección posterior de una partida limpia el valor. El
evento de creación conserva origen y motivo cuando aplica, sin alterar snapshots,
partidas ni datos históricos. El formulario y el historial compartidos por
`/admin` y `/supervisor` muestran origen y el motivo de las no programadas.

Se reutilizaron las columnas existentes de MV-040; no se creó ni ejecutó una
migración, seeder, operación sobre MariaDB, commit ni push. Pendiente: ejecutar
la suite completa en Ubuntu si supera el límite local de Codex.

### MV-044 — ejecución de actividades durante varios días — 2026-11-30

**Estado: implementado y verificado en SQLite aislada.** Se agregó
`MaintenanceActivityCapture::addProgress()`, que mantiene la actividad lógica y
crea un nuevo avance y evento dentro de una transacción. La operación vuelve a
autorizar al actor, bloquea Servicio y actividad, valida el Periodo abierto de la
fecha y conserva la asignación de Supervisor para dicha fecha. El formulario
compartido de Actividades incorpora «Agregar avance» con contexto no editable,
fecha, cantidad y observaciones; el historial muestra sus avances, responsable,
observaciones y total acumulado. No se alteran snapshots, cantidades planeadas,
origen, motivo ni el estado temporal `pending`.

`MaintenanceActivityCaptureTest` aprobó **56 pruebas y 395 aserciones**, incluidas
continuidad en otro Periodo abierto, rechazo de Periodo cerrado, aislamiento de
Servicio/actividad y acción Filament. No se crearon ni ejecutaron migraciones o
seeders, ni se escribieron datos en MariaDB operativa, ni se hizo commit o push.
La suite completa queda pendiente para Ubuntu si excede el límite local de Codex.

### MV-045 — vínculo histórico de actividad con Programa — 2026-11-30

**Estado: implementado y verificado en SQLite aislada.** Se confirmó que la
captura ya limita la partida al Programa activo del mismo Servicio bajo bloqueo,
conserva su FK restrictiva, revisión, cantidad planeada y snapshot, y que los
avances nuevos no modifican esos datos. El historial de Actividades ahora muestra
la referencia histórica de la partida o «Sin partida programada», sin consultar
valores reprogramados ni introducir N+1. Una partida puede conservar varias
actividades independientes.

No se crearon ni ejecutaron migraciones o seeders, ni se escribieron datos en
MariaDB operativa, ni se hizo commit o push. La suite completa queda pendiente
para Ubuntu si excede el límite local de Codex.

### MV-046 — cantidad, estado y obligatoriedad — 2026-12-01

**Estado: implementado y verificado en SQLite aislada.** La captura inicial
guarda el avance real y queda Completada por defecto o En proceso cuando el
operador indica continuación. Un avance posterior puede mantener En proceso o
completar la actividad; las completadas no admiten avances nuevos. Las
actividades históricas Pendientes se pueden finalizar sin inventar cantidad,
siempre que el último Periodo siga abierto. Cada cierre conserva transacción,
bloqueos, autorización, snapshot, partida y cantidades planeadas, y registra su
evento inmutable.

`MaintenanceActivityCaptureTest` aprobó **67 pruebas y 448 aserciones**;
`SupervisorPanelTest`, **5 pruebas y 27 aserciones**. Se validaron cantidades
positivas con máximo dos decimales, desbordamiento, aislamiento de Supervisor,
Periodo cerrado, estados traducidos y las acciones Filament. No se crearon ni
ejecutaron migraciones o seeders, ni se escribieron datos en MariaDB operativa,
ni se hizo commit o push. La evidencia obligatoria permanece fuera de esta fase,
para MV-053.

### MV-047 — modelo y ruta de evidencias — 2026-12-01

**Estado: implementado y pendiente de migración operativa.** Se agregó la estructura
persistente `maintenance_activity_evidences`, con FKs restrictivas a actividad,
avance y usuario, metadatos de un archivo y unicidad por `(disk, path)`. La ruta
relativa segura se genera con IDs internos y UUID; el disk configurable de
evidencias usa por defecto `local` privado y cada fila preserva su disk real.
No se accedió a GCS, no se almacenaron URLs públicas ni se modificó la captura,
avances, estados, Programa o Periodos. La carga, lectura autorizada, procesamiento,
selección para reporte, eliminación/sustitución y obligatoriedad al completar
permanecen en MV-048 a MV-053. `MaintenanceActivityEvidenceTest` aprobó **8
pruebas y 22 aserciones** en SQLite aislada; no se ejecutaron migraciones ni
operaciones sobre MariaDB operativa.

### MV-048 — carga múltiple y consulta privada — 2026-12-01

**Estado: implementado y pendiente de migración operativa de MV-047.** La acción
«Agregar fotografías» del historial de Actividades permite seleccionar el avance,
cargar uno o dos archivos y registrar JPEG/PNG/WebP de hasta 10 MiB en el disk
privado configurado. El servidor reautoriza, bloquea la actividad, vuelve a contar
los límites de dos por avance y cuatro por actividad, y limpia únicamente objetos
nuevos si falla Storage o la base. La ruta de consulta autenticada no recibe paths
del navegador, no publica el storage y aplica la Policy de la actividad.

Actividades completadas pueden recibir evidencia si el Servicio está activo, el
Periodo del avance continúa abierto y la asignación del Supervisor era vigente en
la fecha ejecutada. No cambian estados, cantidades, Programa, avances ni eventos.
No se accedió a GCS ni MariaDB operativa. La concurrencia InnoDB requiere la
instancia MariaDB aislada opt-in, no configurada durante esta verificación; SQLite
no demuestra el bloqueo pesimista. Quedan para MV-049 a MV-053 procesamiento,
miniaturas, optimización, selección de reporte, retención y obligatoriedad.
`MaintenanceActivityEvidence*` aprobó **22 pruebas y 94 aserciones** en SQLite
aislada; las pruebas de regresión `MaintenanceActivity` aprobaron **89 pruebas y
542 aserciones**.

### MV-049 — orientación y dimensiones de evidencias — 2026-12-01

**Estado: implementado y verificado en SQLite aislada.** Las evidencias nuevas se
inspeccionan por contenido, dimensiones y máximo técnico configurable de 24 MP
antes de decodificarse. JPEG con EXIF de orientación 2–8 se normaliza con las
extensiones PHP GD y EXIF, y los metadatos almacenados se toman del JPEG definitivo;
JPEG normal, PNG y WebP no se recodifican. Los temporales de la normalización se
eliminan tanto en éxito como en error, sin alterar el lote transaccional ni evidencias
históricas. No se creó migración ni se accedió a GCS o MariaDB operativa.

La prueba dirigida `MaintenanceActivityEvidenceUploadTest` aprobó **17 pruebas y
134 aserciones**: incluye JPEG reales con EXIF 1–8, sus dimensiones finales,
transparencia PNG y el límite de píxeles. Conversión a WebP, redimensionamiento,
compresión y miniaturas permanecen explícitamente para MV-050.

### FIX-MV-048-01 — evidencias durante captura y avance — 2026-12-02

**Estado: implementado y verificado en SQLite aislada.** Los formularios compartidos
de «Registrar actividad diaria» y «Agregar avance» incluyen la sección opcional
«Evidencias fotográficas». La captura integrada reutiliza los servicios existentes:
al crear actividad toma su primer avance recién creado; al agregar avance usa el
avance devuelto por la operación. Las fotografías quedan vinculadas únicamente a
ese avance y conservan usuario autenticado, disk privado, ruta UUID, inspección,
normalización y límites de MV-048/MV-049. «Agregar fotografías» y «Ver fotografías»
permanecen disponibles para la carga y consulta posteriores.

Los límites siguen siendo dos fotografías por avance y cuatro por actividad. El
formulario permite trabajo sin imágenes, muestra la capacidad acumulada y deshabilita
la carga integrada al llegar a cuatro, sin impedir un avance sin fotografías. Una
transacción exterior revierte actividad o avance, sus eventos y sus metadatos si la
carga falla; el servicio de evidencia elimina únicamente los archivos nuevos de ese
intento. No se exige evidencia para completar: sigue pendiente MV-053.

Pruebas dirigidas: `MaintenanceActivityEvidence*`, **25 pruebas y 156 aserciones**;
`MaintenanceActivityCapture`, **34 pruebas y 199 aserciones**, aprobadas. No se
ejecutaron migraciones, seeders operativos, escrituras en MariaDB operativa, GCS,
commit ni push. La comprobación de concurrencia InnoDB continúa pendiente en MariaDB
aislada; SQLite no demuestra bloqueos pesimistas.

### MV-050 — conversión WebP, optimización y miniaturas — 2026-12-02

**Estado: implementado y verificado en SQLite aislada.** Toda evidencia nueva se
normaliza conforme a MV-049 y después se guarda sólo como WebP principal (máximo
1920 px, calidad 82) y miniatura privada proporcional (máximo 320 px, calidad 75).
No hay ampliación, recorte ni original persistente. La migración pendiente añade
`thumbnail_path` nullable; las filas históricas sin ese valor conservan su consulta
principal. La vista de fotografías carga miniaturas autorizadas cuando existen y
mantiene el enlace principal como fallback histórico.

La operación conserva transacción, bloqueos y compensación: un fallo al convertir,
guardar o persistir elimina las dos rutas nuevas y no deja filas parciales. Las
pruebas dirigidas `MaintenanceActivityEvidence` aprobaron **26 pruebas y 171
aserciones**; `MaintenanceActivityCapture` aprobó **35 pruebas y 203 aserciones**.
No se ejecutaron migraciones, seeders operativos, operaciones sobre MariaDB
operativa, GCS, commit ni push. La suite completa queda pendiente de ejecución
manual en Ubuntu.

### MV-051 — preparación de almacenamiento GCS para evidencias — 2026-12-02

**Estado: preparado y verificado con Storage falso; conectividad real pendiente.**
Se confirmó `spatie/laravel-google-cloud-storage` **2.4.1**, Flysystem GCS
**3.34.0** y el handler instalado
`UniformBucketLevelAccessVisibility`. La clave `visibility_handler` de Laravel
se transforma correctamente a `visibilityHandler` para el proveedor y evita ACL
por objeto, por lo que es compatible con acceso uniforme administrado por IAM.
No se instalaron ni actualizaron dependencias, ni se accedió a Google Cloud.

`MAINTENANCE_EVIDENCE_DISK` continúa con valor predeterminado `local`; el ejemplo
de entorno documenta proyecto, bucket y ruta opcional de credenciales, permitiendo
Application Default Credentials. La carga exige bucket cuando se selecciona `gcs`.
Principal y miniatura siguen usando el mismo disk persistido, y el controlador
comprueba existencia y transmite en streaming desde el disk de la evidencia,
con autorización previa. Las evidencias locales históricas permanecen consultables
aun si futuras cargas eligen GCS. Croquis conserva su disk `gcs` existente sin
cambio de bucket ni registros.

Permisos mínimos recomendados sobre el bucket de evidencias: crear, leer y borrar
objetos nuevos (`storage.objects.create`, `storage.objects.get`,
`storage.objects.delete`), más `storage.objects.list` sólo si el entorno lo
requiere para listados/metadatos. La prueba real queda explícitamente pendiente:
debe usar bucket autorizado de pruebas, prefijo temporal exclusivo, escritura,
lectura, comprobación de existencia y borrado sólo del objeto creado. Las pruebas
aisladas `MaintenanceActivityEvidence` aprobaron **31 pruebas y 188 aserciones**;
`MaintenanceActivityCapture` aprobó **35 pruebas y 203 aserciones**. No se
ejecutaron migraciones, seeders, operaciones GCS reales, commit ni push.

### MV-052 — consulta de imágenes y desempeño — 2026-12-02

**Estado: verificado en SQLite y Storage falso; rendimiento GCS real pendiente.**
El RelationManager compartido presenta únicamente URLs privadas: la lista de tres
actividades con tres avances y tres evidencias no leyó `get` ni `readStream` del
disk. Las miniaturas WebP se solicitan de forma diferida y la principal sólo al
abrir su enlace. Principal y miniatura se transmiten desde el disk persistido de
la evidencia; las pruebas comparan los bytes efectivamente enviados con el tamaño
del objeto en Storage y comprueban código 200 y MIME `image/webp`. En la muestra
WebP aislada de 20 × 10 px se transmitieron **56 bytes** para la principal y
**58 bytes** para la miniatura; son pesos del fixture generado, no una estimación
por resolución. La evidencia histórica sin `thumbnail_path` continúa disponible
por su ruta principal y la ruta de miniatura devuelve 404 sin generar ni modificar
archivos.

Administrador, Jefe de supervisores y Supervisor asignado pueden consultar según
la Policy; un Supervisor ajeno recibe 403. La prueba de invitado reveló que el
middleware `auth` intentaba una ruta `login` inexistente y devolvía 500. Se corrigió
la redirección de invitados al login de Filament administrativo, sin alterar roles,
Policies ni acceso a objetos. Se precargó también `responsible` en el listado para
evitar su consulta por fila. El escenario del historial ejecutó **35 consultas
SQL** durante el primer render Livewire y queda protegido contra regresiones por
la prueba dirigida; no se observaron lecturas de binarios al formar la lista.

Medición reproducible en el entorno aislado: `MaintenanceActivityEvidence` terminó
en **7.504 s** (33 pruebas, 210 aserciones) y `MaintenanceActivityCapture` en
**10.328 s** (35 pruebas, 203 aserciones). Esas duraciones incluyen arranque de
Laravel, fixtures, conversión de imágenes y todas las pruebas del filtro; no son
latencia HTTP ni transferencia de GCS. El consumo de memoria y la latencia aislada
de cada respuesta no se registraron de forma fiable con Storage falso. Tampoco se
midió rendimiento real de GCS. No se ejecutaron migraciones, seeders operativos,
operaciones GCS reales, cambios sobre MariaDB operativa, commit ni push.

### MV-053 — evidencia para completar actividad — 2026-12-02

**Estado: descartada por decisión de negocio; no implementada.** Las fotografías
continúan siendo opcionales para actividades y avances. Se conservan los límites de
dos fotografías por avance y cuatro por actividad, sin alterar estados ni añadir
validaciones que exijan evidencia.

### MV-054 — modelar hallazgos y fecha de detección — 2026-12-02

**Estado: implementado en código y verificado en SQLite aislada; la migración fue
aplicada en MariaDB de desarrollo según el contexto de MV-055.** Se añadió `MaintenanceFinding` y la migración
`2026_12_02_180000_create_maintenance_findings_table`. Cada fila pertenece de forma
restrictiva a un Servicio, su Periodo y el usuario capturista; `detected_at` es
`DATE` y mantiene el día real de detección, independiente de `created_at`. El modelo
exige que el Periodo sea del mismo Servicio y contenga esa fecha, pero no crea
Periodos ni exige que estén abiertos para admitir el registro retrospectivo futuro.

La ubicación es opcional mientras no exista una aprobación que la exija a todo
hallazgo. Si se informa, se valida y persiste como Vía con Tramo de la Planta del
Servicio, o Cambio de vía de esa Planta. FKs `RESTRICT`, índices por Servicio/fecha
y Periodo/fecha y la denegación de borrado del modelo preservan el histórico. No se
implementaron formularios, listado, estados, prioridad, seguimiento, fotografías,
actividades correctivas, inventario, Programa ni permisos nuevos.

`MaintenanceFindingTest` aprobó **12 pruebas y 45 aserciones** en SQLite en
memoria: creación, cast y preservación de fecha, relaciones, ambas alternativas
de ubicación, ubicación sin especificar, Periodo cruzado, fecha fuera del corte,
ubicaciones incompatibles, FKs y no borrado. No se ejecutaron migraciones ni
seeders operativos, operaciones sobre MariaDB real o GCS, commit ni push.

### MV-055 — formulario básico de hallazgos — 2026-12-02

**Estado: implementado y verificado en SQLite aislada.** Se añadió un único
RelationManager `Hallazgos` a las páginas de Servicio de `/admin` y `/supervisor`,
reutilizando `MaintenanceFinding`. La creación se concentra en
`MaintenanceFindingCapture`: reautoriza al actor, determina el Servicio desde el
contexto, asigna `created_by` en servidor y valida Periodo, fecha, descripción y
ubicación antes de persistir. No requirió migraciones adicionales.

La lista queda acotada al Servicio actual y muestra fecha de detección,
descripción, Periodo, ubicación, capturista y fecha de captura. Sólo permite
detalle; no se habilitaron edición ni eliminación. La ubicación sigue opcional.
Como regla conservadora temporal, no se admiten fechas futuras ni capturas en
Periodos cerrados hasta contar con una decisión sobre retrospectiva.

`MaintenanceFindingCaptureTest` aprobó **9 pruebas y 49 aserciones**. También
aprobaron `--filter=MaintenanceFinding` (**21 / 94**),
`--filter=MaintenanceActivityCapture` (**35 / 203**) y `SupervisorPanelTest`
(**5 / 27**), todos en SQLite en memoria. No se ejecutaron migraciones ni seeders
operativos, operaciones GCS, commit o push. La suite completa queda pendiente de
ejecución manual en Ubuntu.

### MV-056 — fotografías de hallazgos — 2026-12-07

**Estado: implementado y verificado en SQLite aislada; migración operativa
pendiente.** Se añadió `MaintenanceFindingEvidence` con su tabla restrictiva y el
flujo de carga privado. Las imágenes JPEG, PNG o WebP válidas reutilizan el
normalizador y optimizador existente para generar WebP principal y miniatura; la
ruta interna se separa de actividades y el disk se conserva por fila.

El formulario de Hallazgos permite adjuntar de forma opcional hasta dos imágenes
en la creación y las acciones del listado permiten agregar o consultar las fotos
posteriormente. La carga valida capacidad y autorización en servidor, limpia los
archivos nuevos si falla y no permite adjuntos en Periodos cerrados. La consulta
se transmite por rutas autenticadas con cabeceras privadas; no genera URLs
públicas. No se añadieron estados, eliminación, GCS real ni cambios a evidencias
de actividades.

`MaintenanceFindingEvidenceUploadTest` aprobó **7 pruebas y 32 aserciones**;
el conjunto dirigido `MaintenanceFinding` aprobó **28 / 126** y
`MaintenanceActivityEvidenceUploadTest` **25 / 188**, en SQLite y Storage fake.
No se ejecutaron migraciones ni seeders operativos, GCS real, commit o push. La
suite completa queda pendiente de ejecución manual en Ubuntu.

### MV-057 — pruebas integrales de captura móvil — 2026-12-07

**Estado: validación técnica automatizada completada en SQLite aislada; validación
física pendiente.** `MobileCaptureWorkflowTest` cubre el recorrido autorizado del
Supervisor en `/supervisor`: captura una actividad programada mediante el
RelationManager, confirma la precarga de la partida y ubicación, registra una
actividad no programada con motivo y Cambio, agrega un avance con fotografía,
registra hallazgos con y sin fotografía y consulta las dos rutas privadas de la
evidencia. Verifica además que no se modifica la cantidad programada, que cada
registro permanece en el Servicio y Periodo correctos y que las fotografías se
guardan en el disk configurado de prueba.

No hay Dusk, Playwright, emulador ni dispositivo físico disponibles en este
entorno, por lo que no se afirmaron comprobaciones visuales en 360, 375, 390, 412
o 768 px, orientación, cámara, teclado virtual, red lenta, cortes de conexión,
tiempos de carga ni GCS real. Las pruebas de dominio y Filament/Livewire confirman
la navegación y los contratos del formulario, pero no sustituyen la matriz manual
en Android/Chrome e iPhone/Safari. Esa validación física queda pendiente antes del
cierre funcional de uso en campo.

No se detectaron defectos que requirieran cambios de interfaz o reglas de negocio.
No se ejecutaron migraciones ni seeders operativos, operaciones GCS reales, commit
ni push; la suite completa queda pendiente de ejecución manual en Ubuntu.

Actualización de captura desde cámara: los cinco `FileUpload` de evidencias
mantienen el selector nativo filtrado a JPEG, PNG y WebP, sin atributo `capture`
que fuerce exclusivamente la cámara. Se hizo explícita la vista previa y la
instrucción de tomar una fotografía o elegir una existente. Android Chrome e iPhone
Safari deciden las opciones concretas del selector nativo; su comprobación física
continúa pendiente. No se añadieron JavaScript, permisos persistentes ni librerías.

### FIX-MV-057-01 — Mi jornada y acceso a captura — 2026-12-07

**Estado: corregido y verificado en SQLite aislada.** Las tarjetas de `Mi jornada`
se reorganizaron como tarjetas responsivas de dos columnas desde `md`, con nombre,
estado, Cliente, Planta, Vigencia y acciones separadas. Se mantiene una sola
ubicación de captura y no se modifican Servicios, Periodos ni reglas de negocio.

El enlace de `Registrar actividad` del tablero, listado y encabezado del Servicio
ahora conserva el contexto del Servicio, selecciona la relación `actividades` y
dirige a la acción de tabla `create` ya existente. `ActivitiesRelationManager`
expone el identificador estable requerido por Filament para montar dicha acción
desde URL; no se creó un formulario ni servicio paralelo. Las pruebas verifican
la URL, la autorización existente y que la acción se monta como apertura desde URL.

`SupervisorPanelTest` aprobó **5 pruebas y 32 aserciones**;
`MaintenanceActivityCaptureTest`, **35 / 210**; `MobileCaptureWorkflowTest`,
**1 / 22**; y `--filter=MaintenanceFinding`, **28 / 126**. La validación visual
física en Android/Chrome e iPhone/Safari continúa pendiente. No se ejecutaron
migraciones, seeders operativos, operaciones sobre MariaDB operativa, commit ni
push; la suite completa queda pendiente de ejecución manual en Ubuntu.

### MV-058 — demostración de captura y evidencias — 2026-12-07

**Estado: guion reproducible y validación automatizada preparados; demostración
real pendiente.** El guion operativo está en `docs/demo-mv058.md`. Define los
datos mínimos de prueba aislados —Servicio activo, Periodo abierto, asignación
vigente de Supervisor, Programa, partida y ubicaciones de la Planta— y recorre
captura programada y no programada, avance, historial, hallazgos y evidencias sin
crear registros en MariaDB operativa.

La ejecución de preparación aprobó `SupervisorPanelTest` (**5 / 33**),
`MobileCaptureWorkflowTest` (**1 / 22**), `MaintenanceActivityCaptureTest`
(**35 / 210**), `MaintenanceFindingCaptureTest` (**9 / 49**), las evidencias de
actividad (**33 / 210**) y las evidencias de hallazgos (**7 / 32**), todas con
SQLite y Storage falso. Pint y `git diff --check` aprobaron. El guion conserva que
las fotografías son opcionales, comprueba límites, rutas privadas, WebP principal
y miniatura, y no afirma validación contra GCS real ni presentación a usuarios.

Quedan pendientes la demostración con participantes, la comprobación física de
Android Chrome e iPhone Safari —incluidas las alternativas del selector nativo de
cámara/archivos— y una prueba GCS contra un bucket aislado. No se ejecutaron
migraciones, seeders operativos, operaciones GCS reales ni cambios sobre datos
operativos; tampoco se ejecutó commit ni push para MV-058.

### MV-059 — diseño de catálogo global de materiales — 2026-12-07

**Estado: diseño documental completado; sin implementación.** Se documentó el
catálogo maestro global y la relación operativa independiente por Planta en
`docs/diseno-catalogo-materiales-mv059.md`. Cada código KP, incluido N/R, es un
material distinto con código único y PK técnica; `plant_materials` será una
relación única reutilizable al reactivar, con estado local separado del estado
global. El diseño no incorpora existencias, movimientos, ajustes ni conversiones.

No se localizó el archivo fuente del catálogo KP en el repositorio; KP077 y KP257
quedan bloqueados para revisión humana antes de cualquier importación. Las unidades
por material, el efecto de la baja global y una posible condición adicional de
saldo permanecen pendientes de aprobación. No se modificó código funcional, BD,
roles, permisos, GCS ni datos operativos; no se ejecutaron migraciones, seeders,
importaciones, commit ni push.

### MV-060 — alta restringida de materiales globales — 2026-12-07

**Estado: ajuste de integridad implementado; validación dirigida pendiente al
cierre de esta tarea; migraciones e inicialización operativa pendientes de
autorización.** `materials` es catálogo maestro global, sin Planta, saldos,
movimientos ni `plant_materials`. Tiene PK técnica, código KP único y normalizado,
descripción repetible, tipo `N/R`, `unit_id` obligatorio y restrictivo a
`maintenance_units`, e indicador global `is_active`. El grupo ya no es `ENUM`:
`material_groups` aporta `name` único, `is_active` y timestamps, y
`materials.material_group_id` es una FK restrictiva obligatoria. N/R son
materiales independientes; el código no cambia después del alta y no existe
borrado desde los Resources.

Los Resources `MaterialResource` y `MaterialGroupResource` se descubren sólo en
`/admin`, usan Policies y acciones de activar/desactivar sin eliminar historial.
Administrador administra; Jefe de supervisores consulta; Supervisor no puede
abrir el panel administrativo ni crear, editar o desactivar. Se añadieron sólo los
permisos idempotentes `maintenance.material-group.*`; el seeder preserva los
roles no relacionados. Un grupo inactivo no puede seleccionarse para alta o
reasignación, pero un material histórico puede conservarlo al editar otro campo.
La carga inicial de cinco grupos está preparada en `MaterialGroupSeeder` y no se
ha ejecutado en MariaDB.
La unidad `Pieza (pza)` se resuelve desde una unidad activa por nombre y símbolo,
sin ID supuesto ni inserción de unidades; si falta, la unidad sigue siendo
obligatoria y el guardado se rechaza. No se aplican conversiones. La confirmación
operativa de Pieza para todos los materiales, el archivo fuente y KP077/KP257
siguen pendientes.

Las pruebas dirigidas `MaterialCatalogTest`, `MaterialGroupCatalogTest`,
`MaintenanceActivityCatalogTest` y `MaintenanceActivityCatalogInterfaceTest`
aprobaron **33 pruebas / 326 aserciones** con SQLite aislado y claves foráneas
activas. Pint y `git diff --check` aprobaron. No se ejecutó la suite completa,
migraciones ni seeders sobre MariaDB operativa; no se importaron materiales ni se
ejecutó commit o push. MV-061 se registra a continuación; MV-062 permanece
pendiente.

### MV-061 — material habilitado por Planta — 2026-12-08

**Estado: implementado y validado en SQLite aislado; migración operativa e
interfaz MV-062 pendientes de autorización.** Se agregó la migración pendiente
`create_plant_materials_table`: PK técnica, FKs restrictivas a `plants` y
`materials`, booleano `is_enabled` por defecto verdadero, timestamps y único
`(plant_id, material_id)`. No contiene catálogo duplicado, cantidades, saldos,
condición, movimientos ni relaciones con inventario. Las relaciones
`Plant::plantMaterials()` y `Material::plantMaterials()` no ocultan registros;
la disponibilidad se consulta mediante un scope explícito que exige material
global activo y habilitación local.

`PlantMaterial::enable()` y `disable()` reutilizan transacción, bloqueo de
material y la autorización `maintenance.plant-material.manage` más el alcance
actual de Planta. Admin y Jefe de supervisores están autorizados; Supervisor no.
Habilitar/reactivar exige material global activo, conserva la misma fila e ID y
es idempotente; deshabilitar es local e idempotente. El modelo impide cambio de
identidad y borrado Eloquent; las FKs impiden borrar Planta o Material referidos.
No se sincronizan bajas globales y locales, ni se tocaron N/R, importación,
existencias, movimientos, interfaces, datos operativos, seeders o migraciones
MariaDB.

`PlantMaterialTest` aprobó **9 pruebas / 43 aserciones** con SQLite `:memory:` y
FKs activas: independencia Planta/N-R, único compuesto, reactivación sin
duplicado, disponibilidad explícita, material inactivo, integridad, autorización
y rechazos de referencias inválidas. La migración queda pendiente de revisión y
ejecución autorizada; MV-062 incorpora la interfaz administrativa siguiente.

### MV-062 — interfaz de materiales habilitados por Planta — 2026-12-08

**Estado: rediseño de interfaz implementado y validado en SQLite aislado; queda
pendiente validación manual.** La acción «Materiales habilitados» abre
`/admin/plants/{record}/materials`, una página dedicada que consulta el catálogo
global de forma paginada. Incluye búsqueda por código/descripción, filtros de
grupo, tipo N/R y estados, dos vistas (Catálogo general y Habilitados en Planta),
estado global/local y controles masivos delimitados a la página actual.

Los cambios de habilitación se mantienen como diferencias de IDs entre páginas,
filtros, búsquedas y vistas hasta Guardar o Descartar; el guardado muestra resumen
y confirmación, reautoriza, valida Planta/Cliente/material y aplica sólo esas
diferencias en transacción. Reactivar conserva la asociación; deshabilitar no la
elimina; un material globalmente inactivo se identifica pero no puede habilitarse.
No se agregaron inventarios, existencias, movimientos ni cambios al catálogo global.

La prueba dirigida `PlantMaterialInterfaceTest` cubre ruta autorizada, búsqueda y
filtro por enum, selección entre páginas, lote de la página actual, descarte,
reactivación sin duplicado, independencia entre Plantas, material inactivo,
rechazo de lote sin escrituras parciales y revocación de permisos. Falta recorrer
manualmente la interfaz de decenas/cientos de materiales antes de cerrar MV-062;
no se ejecutaron migraciones, seeders operativos, commit ni push.

### MV-INVENTARIO-01 — diseño de levantamiento, revisión y aprobación por Planta — 2026-12-09

**Estado: diseño documental pendiente de aprobación; sin implementación.** Se
documentó el flujo en
`docs/diseno-levantamiento-inventario-mv-inventario-01.md`. El Supervisor podrá
proponer un conteo físico desde un Servicio asignado y Periodo operativo usando
el catálogo global activo, sin alterar `plant_materials`, existencias ni
movimientos. El Jefe revisará, devolverá o aprobará; la habilitación local de
materiales se contempla sólo como efecto de una aprobación autorizada, sin
conceder permisos administrativos al Supervisor.

La recomendación es un modelo combinado: el primer conteo aprobado aporta la
evidencia de inventario inicial y los posteriores son conciliaciones por Periodo;
ninguno sobrescribe saldos ni crea movimientos de forma implícita. Quedan para
aprobación la precisión/fracciones de cantidad, el efecto de una habilitación
local desactivada, permisos específicos de captura/revisión, concurrencia de
Servicios simultáneos, correcciones retrospectivas y el tratamiento de
diferencias. No se modificaron código funcional, modelos, migraciones, permisos,
datos, `plant_materials`, Gantt, seeders, commit ni push.

### AUD-INVENTARIO-01 — auditoría y definición de inventario por Servicio — 2026-12-09

**Estado: diseño documental para aprobación; sin implementación.** La decisión
funcional aprobada sustituye el supuesto anterior de saldo único por Planta:
cada Servicio tendrá levantamiento inicial, saldo y movimientos independientes.
La continuidad sólo existe entre reportes de Periodos consecutivos del mismo
Servicio; el cierre de un contrato no se copia a otro de la misma Planta. La
especificación consolidada, escenarios, diccionario propuesto, riesgos y Gantt se
registran en `docs/auditoria-modelo-inventarios-por-servicio.md`.

La auditoría comprobó que `plant_materials` sólo habilita materiales y que aún no
existen tablas/modelos de inventario o reporte operativo. Los permisos y campos
de Periodo sin consumidor actual se conservan como reservas documentadas, no se
eliminan. No se modificaron código funcional, modelos, migraciones, permisos,
datos, seeders, Gantt, commit ni push.

### FIX-AUD-INVENTARIO-01 — resolución documental de cuatro riesgos — 2026-12-09

**Estado: propuesta estructural para aprobación; MV-063 no iniciada.** Se
recomienda resolver la dependencia MV-073/MV-080 con un único snapshot canónico
por Periodo consumido por el Reporte; materializar el inventario inicial una sola
vez mediante movimiento inicial idempotente; reutilizar el ciclo de aprobación
del Periodo y su contrato de cierre; y versionar las líneas del levantamiento
congelando cada revisión enviada. La propuesta y su matriz de campos, fuente de
verdad, casos límite y dependencias Gantt están en
`docs/auditoria-modelo-inventarios-por-servicio.md`.

No se modificaron PHP, SQL, migraciones, datos, permisos ni Gantt; no se iniciaron
MV-063, seeders ni operaciones de BD. Requieren autorización explícita la frontera
final Periodo/Reporte, la conciliación si ya hubo movimientos antes del initial,
el tratamiento de initial cero, actoría durable, el versionado/concurrencia del
levantamiento y otros pendientes de precisión, permisos y simultaneidad.

### CIERRE-INVENTARIO-01 — consolidación y verificación previa a MV-063 — 2026-12-09

**Estado: reglas funcionales consolidadas; esquema y flujo de aprobación aún no
aprobados; no se implementó código.** Se registró que Esteban puede seleccionar
cero, algunas o todas las actividades y ordenarlas para el PDF; las excluidas
permanecen intactas en la operación. La selección no cambia avances, estados,
evidencias, cantidades, movimientos ni saldos. El inventario del Periodo incluye
todos sus movimientos, aunque la actividad relacionada no sea seleccionada.

La inspección de los modelos confirma que una actividad puede abarcar Periodos y
que cada avance identifica su propio Periodo. Se propone seleccionar renglones de
avance del Periodo exacto y congelar los datos necesarios al aprobar; la
estructura y la decisión de reutilizar la aprobación de Periodo siguen pendientes.
También se documentó que actor, fecha y acción de aprobación deben auditarse
desde la primera versión que apruebe, no diferirse hasta MV-087.

Nota posterior: la formalización MV-080 del 2026-12-28 aprueba la cabecera
documental, selección JSON y estado único del Periodo como diseño; esta bitácora
histórica conserva lo que estaba pendiente el 2026-12-09.

MV-063 está listo para diseño conceptual, pero no para migración: faltan precisión
y unidad/redondeo, tipos y efectos/signos de movimientos, secuencia de la FK hacia
líneas de levantamiento (064-A debe preceder a esa FK) y decisión sobre movimiento
ordinario previo/initial cero. Custodia de Servicios simultáneos y habilitación
local afectan después las operaciones MV-064…072; selección editorial y ciclo
Reporte/Periodo afectan MV-080/081+. El Gantt conserva IDs/fechas: MV-063/064 del
07/12 y MV-065 del 08/12 están vencidas y siguen `Por iniciar`; el desfase no se
reestimó. No se modificaron migraciones, datos, permisos ni Gantt.

### MV-063 — estructura base de movimientos auditables — 2026-12-10

**Estado: implementación de esquema/modelos completada; migraciones no aplicadas
a MariaDB operativa; no hay flujo de inventario implementado.** Se añadieron las
tablas `service_material_balances` e `inventory_movements`, enum de tipos,
relaciones Eloquent, validaciones de precisión/consistencia e inmutabilidad de
eventos. La FK al origen de levantamiento se difiere a MV-064. Esto actualiza el
estado de diseño pendiente descrito en la entrada del 2026-12-09; el Gantt no se
modificó.

Las pruebas dirigidas SQLite aprobaron: 16 pruebas, 73 aserciones. La prueba
MariaDB específica fue omitida porque requiere una instancia aislada provisionada;
por tanto, el atributo unsigned DECIMAL no se validó en MariaDB en esta ejecución.
La suite completa aprobó: 611 pruebas ejecutadas, 602 aprobadas, 9 omitidas, 0
fallidas y 3,450 aserciones (código de salida 0). No se ejecutaron migraciones,
seeders ni escrituras de datos operativos; no se cambiaron permisos.

### MV-064-A — captura del levantamiento físico inicial por Servicio — 2026-12-10

**Estado: implementación y pruebas automatizadas en SQLite aislada; pendiente de
validación visual/funcional por responsable y de aplicar migración en una ventana
autorizada.** Se implementó el borrador único por Servicio, edición con control
de versión, envío transaccional con snapshots de materiales y evento auditable.
La captura se limita al Supervisor con asignación vigente y nuevo permiso
`maintenance.inventory.lifting.capture`; el seeder se amplió sólo para crear
ese permiso y asignarlo al rol Supervisor. No se añadieron aprobación, devolución,
materialización, saldos ni movimientos.

La migración MV-064-A no se aplicó a MariaDB operativa. Las pruebas de esta tarea
se ejecutan sobre SQLite `:memory:` con llaves foráneas; la compatibilidad física
de unsigned DECIMAL, bloqueos y concurrencia MariaDB queda pendiente de una
instancia aislada. Las pruebas dirigidas de MV-064-A y permisos sumaron 49
ejecuciones y 451 aserciones aprobadas. La suite completa aprobó 622 pruebas: 612
aprobadas, 10 omitidas y ninguna fallida (3,508 aserciones; código de salida 0).
Pint y `git diff --check` terminaron correctamente. El Gantt no se modificó.

#### FIX-MV-064-A-02 — consolidación de materiales repetidos — 2026-12-11

El borrador ahora agrupa por material el estado completo recibido y suma
cantidades con `BigDecimal` a escala 3 antes de reemplazar las líneas. Se conserva
la restricción única, los registros N/R independientes, las cantidades cero y
las observaciones de partidas repetidas (concatenadas en orden con salto de
línea). Se notifica al Supervisor del material y total consolidado. La prueba
Livewire confirma una sola línea y la misma cantidad después de recargar y volver
a guardar; las pruebas de dominio cubren edición sin acumulación, desbordamiento,
aislamiento entre Servicios y ausencia de efectos contables. Las pruebas dirigidas
aprobaron 14 pruebas y 88 aserciones. La suite completa aprobó 628 pruebas: 618
aprobadas, 10 omitidas y ninguna fallida (3,560 aserciones; código de salida 0).
Pint y `git diff --check` aprobaron. No se ejecutaron migraciones, seeders ni
escrituras en MariaDB operativa.

### MV-064-B — revisión, devolución y aprobación del levantamiento — 2026-12-11

Implementada la consulta administrativa por Servicio en `/admin`, las acciones
de devolución/aprobación y la reapertura de una revisión editable para el
Supervisor asignado. Se agregaron tres permisos de revisión a Administrador y
Jefe de supervisores; no se conceden al Supervisor. Los eventos conservan actor,
fecha, revisión y motivo; las revisiones enviadas y aprobadas se mantienen
inmutables. El reenvío usa una nueva revisión y conserva snapshots anteriores.
La aprobación no crea movimientos, saldos, habilitaciones ni Periodos. No se
modificó el esquema ni se creó migración; MV-064-C permanece pendiente.

Pruebas dirigidas: `--filter=InventoryLifting`, 22 aprobadas y 151 aserciones;
`CatalogAuthorizationAndResourcesTest`, 24 aprobadas y 253 aserciones;
`TrackCatalogAuthorizationAndResourcesTest`, 17 aprobadas y 171 aserciones.
Suite completa SQLite aislada: 636 pruebas, 626 aprobadas, 10 omitidas, 0
fallidas y 3,629 aserciones (código 0). Las omisiones corresponden a siete
pruebas de concurrencia Periodo y dos comprobaciones de esquema/DECIMAL que
requieren MariaDB aislada, más una prueba WebP no disponible en GD. No se
provisionó MariaDB aislada; por ello locks y concurrencia de esta revisión no
quedan validados por motor real. Pint y `git diff --check` aprobaron.

La lectura solicitada de `php artisan migrate:status --database=mariadb` no pudo
conectarse (`Operation not permitted`); no se ejecutaron migraciones, seeders ni
escrituras sobre la base operativa. Pendiente de validación manual de los paneles
y de comprobación MariaDB aislada antes de producción.

### MV-064-C — materialización del inventario inicial aprobado — 2026-12-14

Implementada la operación transaccional desde la revisión administrativa
existente. El movimiento inicial conserva FK restrictiva única a su línea
aprobada; se crea un saldo por Servicio/Material y un movimiento por línea usando
cantidad exacta, fecha del conteo y primer Periodo del Servicio. La acción no
abre Periodos ni sobrescribe saldos/movimientos previos. Repetir una aplicación
completa es idempotente; estados parciales o inconsistentes se bloquean. El
permiso `maintenance.inventory.lifting.materialize` se concede por el seeder a
Administrador y Jefe, nunca a Supervisor.

Pruebas dirigidas SQLite aislada: materialización de cuatro materiales,
cantidades decimales y cero, revisión aprobada vigente, repetición, ausencia de
Periodo, estados no aprobados, permisos, separación por Servicio y N/R, rollback,
página administrativa y modelo de movimientos. Suite completa, Pint y
`git diff --check` pendientes al cierre de implementación. No se ejecutaron
migraciones ni seeders operativos. La consulta previa de `migrate:status` no pudo
conectarse a MariaDB operativa; no hubo escrituras. Pendientes al cierre de
MV-064-C: suite completa, Pint/diff, revisión visual manual y prueba de
concurrencia con MariaDB aislada.

### MV-065 — entradas de inventario — 2026-12-14

Implementado `InventoryEntryRegistration` como única operación de escritura:
revalida acceso al Servicio, exige inventario inicial completamente materializado,
Material activo y habilitado, fecha dentro de un Periodo `open` existente y
cantidad positiva exacta. En una transacción crea un movimiento `entry` y
actualiza el saldo existente Servicio/Material con `BigDecimal`; no crea Periodos
ni saldos, no modifica líneas aprobadas y no altera otros Servicios o el tipo N/R.
La acción está en la página del Servicio en `/admin` y `/supervisor`; el historial
es de sólo lectura. No se crearon migraciones ni permisos.

Se corrigió además la compatibilidad de consulta de MV-064-C: después de entradas
posteriores al inventario inicial, el estado sigue indicando `applied` y repetir
la materialización no duplica movimientos ni restituye el saldo inicial.

Pruebas dirigidas de MV-063/064/065: 62 pruebas, 60 aprobadas, 2 omitidas y 449
aserciones. Suite completa SQLite aislada: 662 pruebas, 652 aprobadas, 10
omitidas, 0 fallidas y 3,861 aserciones (código de salida 0). Las omisiones
requieren MariaDB aislada o GD. Pint (`--dirty --format agent`) y `git diff
--check` aprobaron. No se ejecutaron migraciones ni seeders operativos ni se
escribió en MariaDB operativa.

Pendiente: validación manual en una instancia MariaDB aislada, incluyendo locks y
restricciones DECIMAL reales; confirmación visual/operativa en los paneles. El
esquema actual no permite deduplicar solicitudes distintas: Filament bloquea el
envío mientras Livewire procesa, pero una segunda solicitud posterior se registra
como otra entrada. La idempotencia persistente corresponde a MV-067.

### MV-066 — salidas de inventario ligadas a actividad — 2026-12-15

Implementado `InventoryExitRegistration` y el historial de sólo lectura en ambos
paneles. La salida requiere actividad vigente `pending` o `in_progress` del mismo
Servicio, material activo y habilitado por la Planta, saldo procedente del
inventario inicial completo, cantidad positiva disponible y Periodo abierto
resuelto por fecha. Se registra movimiento `exit` con actividad, actor, fecha,
observaciones y saldos exactos; el descuento y el movimiento son atómicos con
`BigDecimal` y bloqueo del Servicio/actividad/material/Periodo/saldo. No se altera
la actividad, el Programa, Periodos, habilitaciones, ni saldos de otros Servicios.
El control de aplicación completa del inventario inicial ahora es compartido con
MV-065 mediante `InventoryInitialMaterializationGuard`.

Pruebas dirigidas: `InventoryExitRegistrationTest` 16/16 (89 aserciones),
`InventoryEntryRegistrationTest` 16/16 (104), `InventoryInitialMaterializationTest`
10/10 (83) y `Models/InventoryMovementTest` 12/12 (68). Suite completa sobre
SQLite `:memory:`: 686 pruebas, 676 aprobadas, 10 omitidas, ninguna fallida y
4,006 aserciones (código 0). Las omisiones son nueve pruebas MariaDB (siete de
concurrencia de Periodos y dos de esquema/DECIMAL), que requieren una instancia
aislada, y una comprobación de creación WebP no disponible en el runtime. Pint y
`git diff --check` aprobaron. No se ejecutaron
migraciones, seeders operativos ni escrituras en MariaDB.

Pendientes: prueba de bloqueos/concurrencia sobre MariaDB aislada y validación
manual de los paneles. La implementación no incluye clave de idempotencia para
reintentos independientes ni las defensas generales de MV-067/MV-068; no se
deduplican solicitudes distintas. No se añadió migración ni permiso.

### MV-067 — control transaccional de concurrencia del inventario — 2026-12-16

Se consolidó el bloqueo por Servicio y saldo Servicio/Material para las escrituras
de entrada, salida y materialización; las capturas con múltiples consumos ordenan
los materiales para adquirir bloqueos de forma determinística. Las transacciones
SQL reintentan conflictos transitorios hasta tres intentos cuando no hay efectos
externos; agotados los intentos, se comunica un error de validación y se revierte
la operación. La captura que adjunta fotografías no se reintenta como unidad. No
se modificó el esquema. Sólo la materialización inicial es idempotente por línea;
entrada y salida permanecen como operaciones distintas sin clave persistente, y
no se deduplican por fecha, material o cantidad.

Pruebas dirigidas SQLite aislada: 91 pruebas, 85 aprobadas, 6 omitidas y 532
aserciones, sin fallos. Suite completa SQLite `:memory:`: 700 pruebas, 684
aprobadas, 16 omitidas, 0 fallidas y 4,052 aserciones (código de salida 0). Las
seis pruebas nuevas y nueve pruebas existentes requieren MariaDB/InnoDB aislada;
una prueba de WebP se omite por capacidad ausente del runtime. No se encontró ni
configuró el socket MariaDB aislado en este entorno, por lo que la concurrencia
real de InnoDB permanece pendiente y no se considera aprobada. Pint y
`git diff --check` aprobaron. No se ejecutaron migraciones, seeders operativos,
escrituras en MariaDB operativa, commit ni push.

### MV-068 — bloquear existencias negativas — 2026-12-16

La inspección encontró protecciones ya implementadas: `ServiceMaterialBalance` e
`InventoryMovement` validan valores no negativos y el límite `DECIMAL(14,3)` con
`BigDecimal`; `InventoryExitRegistration` vuelve a leer el saldo bajo los bloqueos
de MV-067 y rechaza un consumo mayor antes de registrar movimiento o cambiar el
saldo. La salida exacta hasta `0.000` es válida. La captura diaria delega cada
consumo en el mismo servicio y su transacción revierte actividad, avance y salidas
previas si falla cualquiera de los materiales. La consulta de solo lectura del
esquema MariaDB confirmó saldo, cantidad y ambos saldos auditables como
`DECIMAL(14,3) UNSIGNED`; no fue necesaria una migración. Se actualizaron pruebas,
no código productivo.

Pruebas dirigidas SQLite `:memory:`: 113 pruebas, 105 aprobadas, 8 omitidas y 641
aserciones, sin fallos. Se cubren exceso, consumo exacto y saldo cero, cantidad
fraccionaria, material sin saldo propio aunque otro Servicio lo tenga, aislamiento
N/R, atomicidad mult material, validación del modelo, entradas, materialización y
captura. La suite completa SQLite: 704 pruebas, 688 aprobadas, 16 omitidas, 0
fallidas y 4,072 aserciones (código 0). Las ocho omisiones dirigidas son dos de
esquema físico y seis de concurrencia MariaDB; en la suite se agregan siete de
concurrencia de Periodos y una prueba WebP no disponible. Pint y `git diff --check`
aprobaron. No se ejecutaron migraciones ni escrituras de prueba sobre MariaDB
operativa. La escritura negativa SQL y las pruebas concurrentes permanecen
pendientes de ejecutar en MariaDB/InnoDB aislada; la inspección de tipo no sustituye
esa validación.

### MV-069 — ajustes autorizados de inventario — 2026-12-17

Implementado `InventoryAdjustmentRegistration` y la sección «Ajustes de inventario»
en el detalle del Servicio para `/admin` y `/supervisor`. Administrador/Jefe con
`maintenance.inventory.adjust` pueden registrar incremento o disminución; el
servicio vuelve a verificar rol, permiso, acceso y vigencia del Servicio, estado
de Planta/Cliente, material activo y habilitado, inventario inicial materializado,
saldo propio y Periodo abierto resuelto por fecha. El motivo es obligatorio y se
recorta; cantidades y saldos se calculan con `BigDecimal`. Movimiento y saldo se
guardan atómicamente bajo el bloqueo transaccional existente, sin actividad
asociada ni cambios de esquema. Los movimientos no se editan ni eliminan. El
historial es de sólo lectura; Supervisor no recibe la acción de ajuste, aunque
puede consultar el historial cuando sus permisos actuales lo permitan.

Pruebas dirigidas: `InventoryAdjustmentRegistrationTest` 13/13 (67 aserciones),
`InventoryEntryRegistrationTest` 17/17 (107), `InventoryExitRegistrationTest`
25/25 (148) e `InventoryInitialMaterializationTest` 10/10 (83); Pint y
`git diff --check` aprobaron. Suite completa SQLite `:memory:`: 718 pruebas,
701 aprobadas, 17 omitidas, ninguna fallida y 4,139 aserciones (código 0). Las
pruebas de concurrencia MariaDB aislada se omitieron por falta del socket aislado;
el caso ajuste/entrada está añadido a esa batería, pero la serialización real de
InnoDB permanece pendiente. No se ejecutaron migraciones ni escrituras en la base
operativa; no se hizo commit ni push.

### MV-070 — sustitución con recobro opcional — 2026-12-17

Implementada la captura integrada de «Materiales utilizados» y «Materiales
recuperados» en actividad diaria y avances. Se conservan salidas `exit` MV-066;
los recobros R generan entradas `entry` ligadas a la misma actividad, fecha,
Periodo y actor, reutilizando `InventoryEntryRegistration` con referencia
opcional compatible con MV-065. Las operaciones mantienen cantidades
independientes y precisión `DECIMAL(14,3)`; el historial anterior es de sólo
lectura. No se crearon migraciones, permisos ni flujos de aprobación.

Limitación funcional confirmada: se requiere material R globalmente activo,
habilitado para la Planta y que el inventario inicial aprobado esté aplicado.
FIX-MV-070-01 permite que el primer recobro de un R sin fila de saldo cree una
fila operativa desde `0.000` y registre sólo un movimiento `entry`, dentro de la
misma transacción. No cambia el levantamiento ni inventa movimiento `initial`.
Los recobros siguientes incrementan la misma fila; las entradas generales
MV-065 conservan su requisito de saldo existente. No se habilitan materiales
durante la captura: los R no habilitados se rechazan sin escrituras y requieren
la administración existente.

Pruebas dirigidas: `--filter=MaintenanceActivity` 105 aprobadas y 704
aserciones; `InventoryEntryRegistrationTest` 18/18 (114),
`InventoryExitRegistrationTest` 34/34 (235), `InventoryAdjustmentRegistrationTest`
13/13 (67) e `InventoryInitialMaterializationTest` 10/10 (83). Suite completa
SQLite aislada `:memory:`: 729 pruebas, 711 aprobadas, 18 omitidas, ninguna
fallida y 4,233 aserciones. La prueba de concurrencia para dos primeros recobros
se agregó a la batería MariaDB, pero quedó omitida por no existir socket aislado;
la serialización real de InnoDB permanece pendiente. No se consultó ni modificó
la base operativa. Validación manual de los formularios y ambos paneles sigue
pendiente.

Pendientes para validación manual: comprobar el modal y el historial en ambos
paneles con Administrador/Jefe y comprobar que Supervisor sólo consulta. La
interfaz no usa clave persistente de idempotencia: dos ajustes idénticos pueden
ser legítimos y se registran separadamente; el envío repetido después de terminar
una petición requerirá confirmación operativa. No se considera validada la
concurrencia de MariaDB hasta ejecutar las pruebas con una instancia InnoDB
aislada.

## MV-071 — instalación de material faltante — 2026-12-18

Verificada como modalidad de las capturas existentes, sin funcionalidad nueva.
En «Registrar actividad diaria» y «Agregar avance», el Supervisor selecciona el
concepto correspondiente, captura el trabajo, registra materiales N o R en
«Materiales utilizados» y puede dejar vacía la sección opcional «Materiales
recuperados». `MaintenanceActivityCapture` delega cada consumo a
`InventoryExitRegistration`; sólo una lista explícita de recuperados invoca la
entrada de MV-070. Material activo/habilitado, asignación/autorización, Periodo,
saldo suficiente, transacción y bloqueo existentes siguen aplicando.

La prueba añadida `test_missing_component_installation_records_only_material_exits_when_recovery_is_empty`
comprueba salidas de materiales N y R, saldo final y ausencia de `entry`. La
revisión confirma la separación con sustitución MV-070, recepción MV-065 y
ajustes MV-069. No se incorporó clasificación/detección automática de faltantes,
conceptos nuevos, botones, modelos, permisos ni esquema. La validación de motor
InnoDB concurrente permanece sujeta a contar con MariaDB de pruebas aislada;
pruebas SQLite no acreditan los bloqueos físicos.

## MV-072 — materiales activos sin habilitación operativa por Planta — 2026-12-18

Implementada la decisión funcional de no exigir `plant_materials.is_enabled`
para movimientos operativos actuales. Entradas, salidas, consumos, recobros y
ajustes seleccionan Material activo del catálogo global; se conservaron la
tabla, relaciones, datos de habilitación existentes y la habilitación automática
histórica ligada a aprobar/sincronizar inventarios. No se modificaron registros
ni se realizaron sincronizaciones.

Las entradas generales N/R crean el saldo Servicio/Material en `0.000` si aún no
existe, únicamente después de comprobar el inventario inicial completamente
materializado. Registran `entry` y saldo en la transacción existente, sin crear
`initial` ni tocar la revisión aprobada. Recobros mantienen sólo tipo R y su
primera entrada desde cero; salidas N/R exigen saldo existente y suficiente; los
ajustes conservan permiso y roles actuales y exigen saldo existente. No se
alteraron Periodos, cantidades históricas, autorizaciones, independencia por
Servicio, bloqueos ni trazabilidad.

Validación sobre SQLite en memoria forzada y comprobada por `DatabaseTestCase`:
`MaintenanceActivity` aprobó 105 pruebas y 704 aserciones. Pruebas dirigidas de
entradas, salidas, ajustes, materialización, revisión y concurrencia: 100 pruebas,
91 aprobadas, 9 omitidas y 657 aserciones. Suite completa: 731 pruebas, 712
aprobadas, 19 omitidas, 0 fallidas y 4,265 aserciones (código 0). Las 18 pruebas
que requieren MariaDB aislada no se ejecutaron porque no hay instancia/socket
aislado disponible; una prueba de generación WebP se omitió por soporte faltante
en el runtime. Pint y `git diff --check` quedan registrados en el entregable de
esta implementación. No se ejecutaron migraciones/seeders operativos, no se
consultó ni modificó MariaDB operativa, y no se hizo commit/push.

## MV-073 — diseño del inventario del corte por Periodo — 2026-12-18

**Estado: diseño documentado, listo para revisión; sin implementación.** Se
confirmó sobre modelos y migraciones existentes que los movimientos son
inmutables, tienen asociación explícita al Periodo y fecha operativa
`occurred_at`; el saldo `ServiceMaterialBalance` es únicamente actual y no sirve
para reconstruir un corte histórico después de movimientos posteriores. El
contrato propuesto usa un snapshot canónico único por Periodo y Material,
consumible 1:1 por el reporte futuro.

Para el primer Periodo, `initial` aporta apertura, nunca entradas; los siguientes
parten del cierre congelado del Periodo anterior del mismo Servicio. Materiales
nuevos parten de cero; se mantienen materiales sin movimiento con saldo de
apertura y materiales con movimientos aunque cierren en cero. `entry`, `exit`,
`adjustment_in` y `adjustment_out` se agregan por tipo, se conserva ajuste
positivo/negativo separado y el cierre se calcula con precisión decimal exacta
de tres posiciones. La pertenencia usa `maintenance_period_id`; se valida rango
de `occurred_at`, pertenencia del saldo/Servicio y el instante `as_of`, sin usar
`created_at` como fecha efectiva.

Se propone cálculo provisional de lectura para Periodo abierto y snapshot
inmutable al aprobar, atómico con la transición; cerrar no recalcula. El flujo
actual de Periodos no implementa envío/aprobación: `close()` sólo permite pasar
de aprobado a cerrado. MV-074 debe definir esa integración, backfill controlado
de Periodos históricos, manejo de cortes inconsistentes/futuros y capacidad
decimal de acumulados, además de validación InnoDB aislada. No se implementaron
tablas, modelos, cierres ni continuidad, no se consultó ni modificó MariaDB, y
no se ejecutaron pruebas porque MV-073 no añadió código ejecutable. El Gantt no
fue modificado; MV-074 continúa pendiente.

## MV-074 — cierre y continuidad de saldos — 2026-12-21

**Estado: implementación parcial; falta integrar el snapshot con una transición
real de aprobación de Periodo.** Se añadieron las tablas definitivas
`maintenance_period_inventories` y `maintenance_period_inventory_lines`, con
unicidad por Periodo y por Material, FKs restrictivas, snapshots de catálogo,
apertura/cierre `DECIMAL(14,3)` y flujos `DECIMAL(65,3)`. El dominio
`MaintenancePeriodInventoryConsolidation` calcula provisionalmente sin escribir
y materializa de forma transaccional únicamente Periodos aprobados. Admin/Jefe
usan el permiso actual; Supervisor no puede materializar. Los cortes son
idempotentes e inmutables por Eloquent. Se rechaza materializar antes del inicio
de un Periodo futuro o cuando hay movimientos del Periodo posteriores al instante
guardado. No se generan movimientos ni se mutan saldos operativos.

El primer corte usa movimientos `initial` como apertura; los siguientes toman el
cierre persistido inmediatamente anterior del mismo Servicio. Se conservan
materiales sin movimiento, agotados y añadidos posteriormente, incluidos N/R
independientes. Se validan relaciones, fechas, secuencia aritmética, continuidad
y capacidad decimal con `BigDecimal`. El cierre exige snapshot si el Periodo
actual tiene movimientos o continúa una cadena con snapshot anterior; el
historial del Servicio por sí solo no bloquea un Periodo vacío sin esa
continuidad. El cierre no crea el snapshot. Como no existe envío ni aprobación
operativa del Periodo, la integración queda pendiente en la transacción futura
de aprobación, después de bloqueos y validación y antes del commit. Tampoco se
reconstruyen automáticamente Periodos históricos cerrados sin snapshot.

Pruebas dirigidas: `MaintenancePeriodInventoryConsolidationTest` aprobó 17
pruebas/67 aserciones y `MaintenancePeriodLifecycleTest` aprobó 61/233. La suite
general sobre SQLite `:memory:` aprobó 729 pruebas, omitió 20, no tuvo fallos y
alcanzó 4,332 aserciones (código 0). `InventoryConcurrencyMariaDbTest` quedó
omitida en sus 10 casos por no disponer de socket MariaDB aislado. Pint
(`--dirty --format agent`) y `git diff --check` aprobaron. No se
ejecutaron migraciones o seeders operativos, no se accedió a
`kp_mantenimiento_vias`, no se cambió el Gantt y no se realizó commit/push.

## MV-075 — mínimos y advertencias sencillas de inventario — 2026-12-22

Implementación acotada: `service_material_balances.minimum_quantity` nullable
`DECIMAL(14,3) UNSIGNED`; se configura desde la sección existente de ajustes,
con la autorización actual de Admin/Jefe. Los formularios existentes muestran
una señal visual si el saldo queda por debajo del mínimo y distinguen saldo cero.
El mínimo no bloquea movimientos ni cambia registros auditables o snapshots
MV-074. Pruebas dirigidas sobre SQLite en memoria: 76 aprobadas y 459 aserciones
(modelo, ajustes, salidas y consolidación MV-074). La suite completa se validó
posteriormente en SQLite de pruebas: 757 pruebas, 737 aprobadas, 20 omitidas,
4,438 aserciones y código 0. Las pruebas de InnoDB requieren MariaDB aislada.
No se aplicó la migración a MariaDB operativa ni se ejecutaron seeders. La
validación manual de presentación queda pendiente del usuario.

## MV-076 — consulta de existencias y movimientos — 2026-12-22

Se agregan secciones de sólo lectura al detalle existente del Servicio en `/admin`
y `/supervisor`. Existencias incluye materiales N/R, saldo cero y materiales
inactivos con saldo, mínimo opcional y estado. El historial muestra los cinco
tipos de movimiento y filtra por Periodo, Material y tipo. Las consultas quedan
limitadas al Servicio autorizado y no escriben datos. Pruebas dirigidas: 114
aprobadas y 747 aserciones; suite completa: 757 pruebas, 737 aprobadas y 20
omitidas, 4,438 aserciones, código 0. Pint y `git diff --check` aprobaron. Las
20 omisiones corresponden a pruebas MariaDB que requieren socket aislado. Falta
revisión visual manual en navegador.

## MV-077 — verificación de histórico y ajustes — 2026-12-22

Verificación acotada: MV-076 está registrada en Git (`ef67324`). Los flujos
ordinarios crean movimientos mediante servicios de dominio; no se encontraron
rutas de escritura, acciones Filament de edición/eliminación ni escrituras
masivas a `inventory_movements`. El modelo rechaza actualizar o borrar un
movimiento por Eloquent. Esto protege los flujos de aplicación revisados, no
impide cambios mediante SQL directo, query builder o credenciales de base de
datos con permisos de escritura.

Los ajustes positivos/negativos usan `BigDecimal`, motivo obligatorio, Periodo
abierto y autorización de Administrador/Jefe; se agregan como movimiento nuevo,
actualizando atómicamente el saldo del Servicio/Material. Los modelos de snapshot
y línea rechazan actualización/eliminación Eloquent y la materialización devuelve
el snapshot existente; no recalcula cortes ni toca saldos o movimientos. Se
añadieron pruebas para conservar entradas, salidas y recobros históricos después
de un ajuste y para rechazar mutaciones/eliminación de cabecera y líneas del
snapshot. Sin defecto productivo demostrado; no cambió código de aplicación.

Pruebas dirigidas SQLite `:memory:`: 101 aprobadas, 682 aserciones. Suite
completa: 759 pruebas, 739 aprobadas, 20 omitidas, 0 fallidas, 4,453 aserciones
(código 0). Las 20 omisiones requieren una instancia MariaDB/InnoDB aislada y
socket autorizado; las garantías de bloqueo concurrente permanecen pendientes.
No se ejecutaron migraciones, seeders ni pruebas destructivas en MariaDB
operativa. No hubo cambios de permisos, esquema, snapshots ni registros
operativos.

## MV-078 — circuito completo de inventario — 2026-12-28

Se verificó con las pruebas existentes el levantamiento y materialización
inicial, entradas N/R, salidas, recobros asociados a actividades, ajustes,
consulta autorizada, cálculo y continuidad entre Periodos. Se cubren saldos no
negativos, precisión decimal e inmutabilidad del histórico y los snapshots.
No se detectaron defectos productivos durante la validación.

Pruebas dirigidas: 214 aprobadas, 1,297 aserciones. Suite completa: 759 pruebas,
739 aprobadas, 20 omitidas, ninguna fallida y 4,453 aserciones (código 0).
Se utilizó `testing` con SQLite `:memory:`; `DatabaseTestCase` comprobó la
conexión efectiva y claves foráneas antes de preparar el esquema. Los seeders
necesarios se ejecutaron únicamente en ese entorno temporal. Las 20 pruebas
MariaDB/InnoDB quedaron omitidas y la concurrencia real sigue pendiente de
validación en una instancia aislada.

Como evidencia manual previamente verificada e informada por el responsable,
el Servicio 4, Periodo 6, presenta 18 movimientos y siete saldos conciliados.
Esa evidencia no se volvió a consultar durante esta ejecución. La aprobación
formal de Periodos y su integración con la materialización definitiva permanecen
pendientes. No se ejecutaron migraciones ni seeders sobre MariaDB operativa y no
se modificaron datos operativos.

## MV-079 — seguimiento de hallazgos — 2026-12-28

La captura, consulta por Servicio y evidencias privadas opcionales existentes se
conservan. Se añade la acción «Marcar atendido», disponible para usuarios autorizados
con el permiso de captura existente, Servicio operable, asignación vigente para
Supervisor y Periodo actual abierto. Conserva detección, Periodo original,
descripción y evidencias; guarda el instante y usuario de atención. La pestaña
permite filtrar atendidos y hallazgos sin atención registrada, incluidos los
detectados en Periodos anteriores, sin duplicar registros.

La migración aditiva `2026_12_28_000001_add_resolution_to_maintenance_findings_table`
añade `resolved_at` y `resolved_by` opcionales; no se ha aplicado en MariaDB
operativa. Los hallazgos anteriores sin atención registrada no prueban su estado
histórico real. Para MV-080, la identificación de atenciones por Periodo exige
cruzar su fecha con los límites de los Periodos; no existe una FK al corte de
atención ni datos de atención anteriores a MV-079. No se implementó reporte,
aprobación de Periodos ni reapertura. La reversión de la migración eliminaría
los datos de atención capturados.

Pruebas dirigidas SQLite en memoria: 38 aprobadas, 217 aserciones. Suite completa:
763 pruebas, 743 aprobadas, 20 omitidas, 0 fallidas y 4,489 aserciones (código 0).
Las 20 omisiones requieren MariaDB aislada; queda pendiente la validación manual
de la acción y filtros en ambos paneles. No se ejecutaron migraciones ni seeders
operativos, ni se modificaron datos reales.

## MV-080 — diseño de reporte único por Periodo — 2026-12-28

**Diseño aprobado documentalmente; implementación pendiente en las actividades posteriores.** Se contrastaron código,
migraciones, decisiones anteriores, fuentes funcionales y Gantt MV-081–MV-090.
El Periodo identifica el corte; los avances aportan el Periodo exacto, las fotos
privadas se vinculan al avance o hallazgo y MV-074 aporta el inventario canónico.
MV-079 permite identificar atenciones registradas por fecha, con la limitación
de datos históricos indicada en su apartado. La migración de MV-079 permanece
pendiente de aplicación operativa según el último estado documentado; no se
consultó MariaDB para volver a comprobarlo.

Se aprueba como diseño una cabecera documental 1:1 y selecciones JSON ordenadas de IDs, sin
duplicar líneas de inventario ni fotografías; la integridad de esas referencias
recae en validación de servidor. El Periodo será la fuente única de aprobación
del Reporte. El diseño, sus alternativas y límites están en modelo-datos; la secuencia
y la coordinación entre snapshot, PDF y aprobación están en arquitectura.

Pendientes: decisiones restantes listadas en decisiones-tecnicas; implementación
del flujo de envío/devolución/aprobación, concurrencia de las
capturas y cálculo provisional durante revisión; disponibilidad del formato
oficial y del croquis; folio P-04 y fotos P-03; validación InnoDB aislada en la
implementación futura. No se encontró el archivo del formato oficial: se consultó
la descripción funcional, no una plantilla real. No se ejecutaron pruebas,
migraciones, seeders ni operaciones sobre MariaDB; MV-080 sólo modifica
documentación y no inicia MV-081.

El responsable formalizó el 2026-12-28 la cabecera, JSON y aprobación única;
un Periodo aprobado no regresa a captura ordinaria. Para Servicios `none` no se
exige PDF ni revisión editorial periódica; su cierre operativo e integración con
snapshot siguen pendientes. La fuente institucional del PDF debe contrastarse
antes de implementar su plantilla.

## MV-081 — envío del Periodo a revisión — 2026-12-28

Se implementó `open → submitted` desde el detalle del Servicio en ambos paneles,
con reautorización por Servicio y permiso existente, actor y fecha. El envío no
aprueba ni materializa el corte. Las capturas posteriores verifican el Periodo
abierto; se corrigió el bloqueo concurrente al crear hallazgos y consultar su
Periodo para agregar evidencias. La atención posterior de hallazgos sigue
utilizando un Periodo abierto de atención. El cierre operativo de Servicios
`none`, la revisión y la aprobación con materialización siguen pendientes.

El envío no está disponible para Servicios `none` y sólo se permite desde el
día final del Periodo, según la zona horaria configurada; los cortes se muestran
como lista con fechas y estados en el detalle del Servicio.

La migración aditiva `2026_12_28_000001_add_submitted_by_to_maintenance_periods_table`
añade una referencia nullable al usuario que envió el corte; no se aplicó en
MariaDB operativa ni reconstruye actores históricos. Su reversión elimina ese
dato. Se requiere aplicarla por separado en el despliegue autorizado antes de
utilizar la funcionalidad.

Suite SQLite en memoria tras los ajustes: 774 pruebas, 752 aprobadas, 22 omitidas,
0 fallidas, 4,549 aserciones y código 0. Las omisiones requieren MariaDB aislada; entre ellas
están las dos nuevas pruebas de concurrencia de envío y captura. Quedan pendientes
esa validación InnoDB y la prueba manual en ambos paneles. No se ejecutaron
migraciones ni seeders operativos y no se modificaron datos reales.

## MV-030 — apertura asistida de Periodos — 2026-12-29

El detalle administrativo del Servicio permite a Administrador/Jefe con permiso
consultar el siguiente rango y confirmar la apertura mediante el ciclo existente.
Las fechas semanales, quincenales y mensuales se calculan con el anclaje aprobado;
`none` mantiene fechas manuales. La confirmación revalida la propuesta bajo el
bloqueo del Servicio y las fechas existentes no son editables desde el modelo.
El Supervisor no puede abrir manualmente; permanece la apertura automática de
MV-030-A durante la captura, sin nuevos automatismos. No se modificó MV-081 ni se
aplicaron migraciones o seeders operativos. La validación manual del formulario y
de MV-081, y la concurrencia real en MariaDB aislada, permanecen pendientes.

Pruebas dirigidas de ciclo y modelo: 112 aprobadas y 440 aserciones. Suite
completa SQLite en memoria: 782 pruebas, 760 aprobadas, 22 omitidas, ninguna
fallida, 4.600 aserciones y código 0. Las omisiones requieren MariaDB aislada.

## Integridad cronológica del inventario — 2026-12-29

Entradas, salidas y ajustes rechazan fechas anteriores al último movimiento del
mismo Servicio y material, dentro de la transacción. La materialización inicial
exige una fecha del primer Periodo y conserva su estado aplicado después de
operaciones posteriores válidas. La regla no corrige datos históricos ni altera
la aprobación de Periodos pendiente.

Suite SQLite en memoria: 796 pruebas, 773 aprobadas, 23 omitidas, ninguna fallida
y 4.669 aserciones. La nueva prueba de concurrencia con fechas distintas, junto a
las demás pruebas InnoDB, queda pendiente de ejecución en MariaDB aislada. No se
ejecutaron migraciones ni seeders operativos y no se modificaron datos reales.

## Consulta de inventario por Periodo — 2026-12-29

El detalle del Servicio permite consultar el cálculo provisional de un Periodo
abierto y los snapshots definitivos existentes de Periodos aprobados o cerrados,
con permiso de consulta y acceso al Servicio. No modifica MV-081 ni materializa
cortes. Las pruebas dirigidas de consolidación, ciclo de Periodos y panel
Supervisor aprobaron en SQLite en memoria: 120 pruebas y 554 aserciones.
La suite completa en SQLite en memoria terminó con código 0: 803 pruebas,
780 aprobadas, 23 omitidas, ninguna fallida y 4.710 aserciones. Las omisiones
requieren MariaDB aislada; la validación visual permanece pendiente. El esquema
y los roles de prueba se prepararon únicamente en SQLite en memoria; no se
ejecutaron migraciones ni seeders en MariaDB operativa.
