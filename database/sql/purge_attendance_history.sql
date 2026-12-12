-- ============================================================================
-- Limpieza de historial de asistencia e incidencias (MySQL / MariaDB).
--
-- Deja la base como si el sistema acabara de arrancar: se conservan usuarios,
-- horarios, roles, permisos, festivos y la configuración de nómina; se borran
-- las checadas y las incidencias anteriores a la fecha de corte.
--
-- ANTES DE CORRER NADA:
--   1. Respalda la base:
--      mysqldump -u USUARIO -p BASE_DE_DATOS > respaldo_antes_de_limpiar.sql
--   2. Cambia @corte por el primer día del periodo de nómina actual.
--      Si no sabes cuál es, abre /incidencias: ahí aparece el periodo vigente
--      («Semana · 7 – 13 dic 2026», por ejemplo) y su primer día es el corte.
--      También puedes usar el comando de Laravel, que lo calcula solo:
--          php artisan incidents:purge-history            (pide confirmación)
--          php artisan incidents:purge-history --force     (sin preguntar)
-- ============================================================================

SET @corte = '2026-12-07';   -- <-- CAMBIA ESTA FECHA

-- 1) Vista previa: cuánto se va a borrar.
SELECT COUNT(*) AS asistencia_a_borrar FROM attendance_records WHERE `date` < @corte;
SELECT COUNT(*) AS incidencias_a_borrar FROM incidents WHERE occurred_on < @corte;

-- 2) Borrado. Va en una transacción: si algo falla, no se guarda nada.
START TRANSACTION;

DELETE FROM incident_comments
 WHERE incident_id IN (SELECT id FROM incidents WHERE occurred_on < @corte);

DELETE FROM incidents          WHERE occurred_on < @corte;
DELETE FROM attendance_records WHERE `date`       < @corte;

COMMIT;

-- 3) Verificación: estas dos consultas deben devolver 0.
SELECT COUNT(*) AS asistencia_anterior FROM attendance_records WHERE `date` < @corte;
SELECT COUNT(*) AS incidencias_anterior FROM incidents WHERE occurred_on < @corte;


-- ============================================================================
-- VARIANTES
-- ============================================================================

-- A) Borrar TODO lo anterior a hoy (deja el periodo actual a medias, solo de hoy en adelante).
--    DELETE de las mismas tablas cambiando el corte:
--      SET @corte = CURDATE();

-- B) Empezar de cero: borrar toda la asistencia y todas las incidencias,
--    incluido el periodo actual. Equivale a un sistema recién instalado.
--    SET FOREIGN_KEY_CHECKS = 0;
--    TRUNCATE TABLE incident_comments;
--    TRUNCATE TABLE incidents;
--    TRUNCATE TABLE attendance_records;
--    SET FOREIGN_KEY_CHECKS = 1;

-- C) No borrar, solo archivar las incidencias viejas (si prefieres conservarlas fuera):
--    CREATE TABLE incidents_backup AS SELECT * FROM incidents WHERE occurred_on < '2026-12-07';
