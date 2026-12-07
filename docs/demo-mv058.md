# MV-058 — Guion de demostración: captura y evidencias

Fecha de preparación: 2026-12-07. Este guion demuestra los flujos existentes de
captura y evidencias; no crea datos en MariaDB operativa, no genera PDF ni añade
pantallas. Las fotografías son opcionales: MV-053 fue descartada.

## Datos de demostración

Preparar el escenario en una base autorizada para demostración o, para la prueba
automatizada, mediante las factories y el `RolePermissionSeeder` ya usados por
`MobileCaptureWorkflowTest` dentro de `DatabaseTestCase`. No ejecutar seeders
operativos ni reutilizar datos de producción.

| Dato | Condición necesaria |
| --- | --- |
| Usuarios | Un Supervisor, un Administrador o Jefe de supervisores; cada uno con su rol existente. |
| Servicio | Cliente y Planta activos; Servicio activo y asignado al Supervisor para la fecha de demostración. |
| Periodo | Un Periodo `open` del mismo Servicio que contenga las fechas elegidas. |
| Programa | Un Programa activo con una partida vigente: concepto, unidad y ubicación válida. |
| Ubicaciones | Una Vía activa con Tramo activo de la Planta, y un Cambio activo de la misma Planta para la actividad no programada. |
| Catálogo | Un concepto y una unidad activos para la actividad no programada. |
| Evidencias | Disk privado configurado en el entorno de demostración y fotografías JPEG, PNG o WebP válidas, de hasta 10 MiB cada una. |

El escenario automatizado usa el 10–15 de diciembre de 2026, una asignación
vigente, una partida de cantidad programada 100.00, una Vía con Tramo y un Cambio.
Es sólo un fixture aislado: no representa ni modifica información operativa.

## Guion operativo

| Paso | Perfil | Acción | Resultado esperado | Evidencia automatizada |
| --- | --- | --- | --- | --- |
| 1 | Supervisor | Iniciar sesión en `/supervisor` y abrir **Mi jornada**. | Sólo aparecen sus Servicios activos asignados; cada tarjeta muestra Servicio, estado, Cliente, Planta, Vigencia y acciones. | `SupervisorPanelTest`, `MobileCaptureWorkflowTest`. |
| 2 | Supervisor | En una tarjeta autorizada, usar **Registrar actividad**. | Se abre la acción existente **Registrar actividad diaria** en el Servicio y no un formulario paralelo. | `MaintenanceActivityCaptureTest`, `SupervisorPanelTest`. |
| 3 | Supervisor | Seleccionar una partida del Programa, verificar concepto, unidad y ubicación precargados; indicar fecha, cantidad y, opcionalmente, hasta dos fotografías. Guardar como **En proceso**. | Se crea una actividad programada, su primer avance y su evento; las fotografías opcionales quedan en ese avance. La cantidad programada no cambia. | `MaintenanceActivityCaptureTest`, `MaintenanceActivityEvidenceUploadTest`. |
| 4 | Supervisor | Crear otra actividad sin partida, elegir un concepto y unidad activos, el Cambio de la Planta, fecha, cantidad y motivo de desviación. | Se crea una actividad no programada independiente, con justificación y ubicación real; no se modifica el Programa. | `MaintenanceActivityCaptureTest`, `MobileCaptureWorkflowTest`. |
| 5 | Supervisor | En la actividad En proceso, usar **Agregar avance** con nueva fecha, cantidad y una fotografía opcional; marcarla Completada si corresponde. | Se conserva la actividad, se crea un avance nuevo y el total acumulado refleja ambas cantidades. El cierre no altera la partida ni su cantidad programada. | `MaintenanceActivityCaptureTest`, `MobileCaptureWorkflowTest`. |
| 6 | Supervisor | Abrir **Mis registros** y la relación **Actividades**. | Se ven fecha, cantidad/unidad, origen, ubicación, responsable, avances, total acumulado y estado. | `MaintenanceActivityCaptureTest`. |
| 7 | Supervisor | En **Hallazgos**, registrar uno con `detected_at` dentro del Periodo, descripción y fotografía opcional. Registrar un segundo hallazgo sin fotografía. | Ambos hallazgos pertenecen al Servicio y Periodo; `detected_at` conserva la fecha observada y `created_at` la auditoría de registro. La falta de foto no bloquea el guardado. | `MaintenanceFindingCaptureTest`, `MaintenanceFindingEvidenceUploadTest`, `MobileCaptureWorkflowTest`. |
| 8 | Supervisor | Usar **Agregar fotografías** sobre el hallazgo sin imagen. Luego usar **Ver fotografías** en actividad y hallazgo. | Se admiten hasta dos fotos por hallazgo; se muestran miniaturas y se abre la fotografía principal por rutas autenticadas. | `MaintenanceActivityEvidenceUploadTest`, `MaintenanceFindingEvidenceUploadTest`. |
| 9 | Administrador o Jefe autorizado | Abrir el mismo Servicio desde `/admin` y consultar Actividades, avances, Hallazgos y fotografías. | La consulta se realiza con las Policies existentes; no se conceden permisos nuevos al Supervisor ni acceso a Servicios ajenos. | `SupervisorPanelTest`, `MaintenanceActivityCaptureTest`, `MaintenanceFindingCaptureTest`, pruebas de evidencias. |

## Controles que se deben explicar durante la demostración

- La captura exige Servicio activo, Programa/partida válidos cuando se usa una
  partida, Periodo abierto y fecha dentro de ese Periodo.
- Toda actividad requiere ubicación real: Vía con Tramo o Cambio de vía, ambos
  activos y pertenecientes a la Planta del Servicio.
- Una actividad no programada requiere motivo de desviación. Cada guardado crea
  una actividad independiente; no hay avances ni cantidades ficticias.
- La fotografía es opcional. Se limita a dos por avance y cuatro por actividad;
  cada hallazgo permite hasta dos. Las cargas nuevas generan un principal y una
  miniatura WebP privados y persisten el disk realmente utilizado por la fila.
- Las rutas de fotografías autorizan antes de transmitir el archivo. Un Supervisor
  ajeno no puede consultar ni cargar en Servicios que no tiene asignados.
- No afirmar que los archivos se guardan en GCS durante esta demostración: la
  integración está preparada y probada con Storage falso, pero no se realizaron
  operaciones reales contra GCS.

## Límites y pendientes que deben comunicarse

- La demostración automatizada usa SQLite y Storage falso; no equivale a una
  presentación a usuarios reales ni a una prueba contra MariaDB operativa.
- No hay navegador automatizado ni validación física de Android Chrome o iPhone
  Safari. El selector nativo no fuerza `capture`, por lo que conserva la elección
  de cámara o archivo que ofrezca cada navegador; la comprobación física de esas
  opciones sigue pendiente.
- No se implementan reporte PDF, inventario, evidencias obligatorias, cambios de
  permisos ni operaciones GCS como parte de MV-058.

## Trazabilidad de pruebas

Ejecutar únicamente contra la base de pruebas aislada:

```bash
php artisan test tests/Feature/SupervisorPanelTest.php --compact
php artisan test tests/Feature/MobileCaptureWorkflowTest.php --compact
php artisan test tests/Feature/MaintenanceActivityCaptureTest.php --compact
php artisan test tests/Feature/MaintenanceFindingCaptureTest.php --compact
php artisan test tests/Feature/MaintenanceActivityEvidenceTest.php tests/Feature/MaintenanceActivityEvidenceUploadTest.php --compact
php artisan test tests/Feature/MaintenanceFindingEvidenceUploadTest.php --compact
vendor/bin/pint --test --dirty
git diff --check
```

Los resultados de la ejecución de preparación se registran en
`docs/estado-proyecto.md`. Antes de presentar, repetir sólo estos comandos tras
preparar el entorno de demostración, sin migraciones, seeders operativos ni datos
ficticios en MariaDB operativa.
