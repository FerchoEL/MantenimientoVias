-- MV-036 recovery for the confirmed partial schema in kp_mantenimiento_vias.
-- Do not run without an approved logical backup and the preflight checks below.
-- This script does not delete or recreate maintenance_work_program_items.
-- It removes only MV-036 partial tables, columns, FK and index so the corrected
-- pending migration can run from a clean baseline.

-- Preflight: every value must match before continuing.
SELECT COUNT(*) AS programs FROM maintenance_work_programs; -- expected 0
SELECT COUNT(*) AS events FROM maintenance_work_program_events; -- expected 0
SELECT id, maintenance_service_id, concept_name, quantity, unit_symbol, status,
       cancelled_by, cancelled_at, cancellation_reason
FROM maintenance_work_program_items
WHERE id IN (1, 2)
ORDER BY id;
-- Expected: (1, 1, Alineación de vía, 200.00, M, planned) and
--           (2, 1, Limpieza general de vía, 10.00, M2, planned), with null cancellation data.

-- Stop immediately if the preflight differs. The following statements are intentionally
-- explicit for the MariaDB objects found during the 2026-11-23 audit.
DROP TABLE maintenance_work_program_events;

ALTER TABLE maintenance_work_program_items
    DROP FOREIGN KEY maintenance_work_program_items_cancelled_by_foreign;
ALTER TABLE maintenance_work_program_items
    DROP INDEX work_item_service_status_index;
ALTER TABLE maintenance_work_program_items
    DROP COLUMN status,
    DROP COLUMN cancelled_by,
    DROP COLUMN cancelled_at,
    DROP COLUMN cancellation_reason;

DROP TABLE maintenance_work_programs;

-- Post-recovery proof: the two MV-034/MV-035 rows must still exist unchanged.
SELECT id, maintenance_service_id, concept_name, quantity, unit_symbol
FROM maintenance_work_program_items
WHERE id IN (1, 2)
ORDER BY id;
