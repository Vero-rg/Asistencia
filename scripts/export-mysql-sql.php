#!/usr/bin/env php
<?php

/**
 * Exporta el esquema y los datos de demostración de MySQL a archivos .sql listos
 * para importar desde phpMyAdmin (no requiere mysqldump).
 *
 * Uso:
 *
 *     php artisan db:seed --class=DemoDataSeeder   # opcional, datos ficticios
 *     php scripts/export-mysql-sql.php
 *
 * Genera:
 *
 *     database/sql/01-esquema.sql     estructura + migraciones + catálogos base
 *     database/sql/02-datos-demo.sql  personal, asistencia e incidencias ficticias
 */

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$connection = DB::connection();
$driver = $connection->getDriverName();

if ($driver !== 'mysql') {
    fwrite(STDERR, "Este script requiere una conexión MySQL (actual: {$driver}).\n");
    exit(1);
}

/** @var PDO $pdo */
$pdo = $connection->getPdo();
$database = $connection->getDatabaseName();
$outputDir = dirname(__DIR__).'/database/sql';

if (! is_dir($outputDir) && ! mkdir($outputDir, 0755, true) && ! is_dir($outputDir)) {
    fwrite(STDERR, "No se pudo crear el directorio {$outputDir}.\n");
    exit(1);
}

/**
 * Tables of the current database.
 *
 * @return array<int, string>
 */
function tableNames(PDO $pdo): array
{
    $rows = $pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_NUM);

    return array_map(static fn (array $row): string => (string) $row[0], $rows);
}

/**
 * DROP TABLE + CREATE TABLE statements of the given tables.
 *
 * @param  array<int, string>  $tables
 */
function createTableStatements(PDO $pdo, array $tables): string
{
    $sql = '';

    foreach ($tables as $table) {
        $row = $pdo->query("SHOW CREATE TABLE `{$table}`")->fetch(PDO::FETCH_NUM);

        if (! is_array($row) || ! isset($row[1])) {
            continue;
        }

        $create = (string) $row[1];
        $create = preg_replace('/ AUTO_INCREMENT=\d+/', '', $create) ?? $create;
        // Normalized so the file can be imported on MySQL 5.7, MySQL 8 and MariaDB.
        $create = str_replace('utf8mb4_0900_ai_ci', 'utf8mb4_unicode_ci', $create);

        $sql .= "DROP TABLE IF EXISTS `{$table}`;\n{$create};\n\n";
    }

    return $sql;
}

/**
 * INSERT statements for the rows of a table.
 */
function insertStatements(PDO $pdo, string $table, string $where = '', string $orderBy = '', string $verb = 'INSERT INTO'): string
{
    $query = "SELECT * FROM `{$table}`"
        .($where !== '' ? " WHERE {$where}" : '')
        .($orderBy !== '' ? " ORDER BY {$orderBy}" : '');

    $rows = $pdo->query($query)->fetchAll(PDO::FETCH_ASSOC);

    if ($rows === []) {
        return '';
    }

    $columns = array_keys($rows[0]);
    $columnList = implode(', ', array_map(static fn (string $column): string => "`{$column}`", $columns));
    $sql = '';

    foreach ($rows as $row) {
        $values = array_map(
            static fn (mixed $value): string => $value === null ? 'NULL' : (string) $pdo->quote((string) $value),
            array_values($row),
        );

        $sql .= "{$verb} `{$table}` ({$columnList}) VALUES (".implode(', ', $values).");\n";
    }

    return $sql."\n";
}

/**
 * Header comment shared by both files.
 */
function sqlHeader(string $title, string $database, string $generatedAt, string $notes): string
{
    return <<<SQL
-- =====================================================================
-- Sistema de Asistencia — {$title}
-- Base de datos de origen: {$database}
-- Generado: {$generatedAt} con scripts/export-mysql-sql.php
--
-- Cómo importarlo en phpMyAdmin
--   1. Selecciona la base de datos destino en la columna izquierda.
--   2. Pestaña «Importar» → «Seleccionar archivo» → este archivo .sql.
--   3. «Continuar» (no cambies la codificación: debe ser utf-8).
--
{$notes}
-- =====================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;
SET UNIQUE_CHECKS = 0;

SQL;
}

$generatedAt = now()->format('Y-m-d H:i');
$tables = tableNames($pdo);
sort($tables);

// ---------------------------------------------------------------------------
// 01. Esquema + migraciones + catálogos base
// ---------------------------------------------------------------------------

$adminEmail = (string) config('admin.email');

$schema = sqlHeader(
    '01. Esquema de la base de datos (MySQL / MariaDB)',
    $database,
    $generatedAt,
    "-- Contenido:\n"
    .'--   * Estructura (CREATE TABLE) de las '.count($tables)." tablas del sistema.\n"
    ."--   * Filas de la tabla `migrations`: las migraciones quedan marcadas como\n"
    ."--     aplicadas, así `php artisan migrate` no intentará crearlas otra vez.\n"
    ."--   * Catálogos base: roles, permisos, horarios y usuario administrador.\n"
    ."--\n"
    ."-- Notas:\n"
    ."--   * Si la base destino ya tenía tablas, se eliminan y se recrean (DROP TABLE).\n"
    ."--   * La colación se normalizó a utf8mb4_unicode_ci para que funcione igual en\n"
    ."--     MySQL 5.7, MySQL 8 y MariaDB.\n"
    ."--   * El usuario administrador conserva la contraseña definida en el .env del\n"
    .'--     servidor de origen (ADMIN_EMAIL / ADMIN_PASSWORD).',
);

$schema .= "-- ---------------------------------------------------------------------\n";
$schema .= "-- Estructura de las tablas\n";
$schema .= "-- ---------------------------------------------------------------------\n\n";
$schema .= createTableStatements($pdo, $tables);

$schema .= "-- ---------------------------------------------------------------------\n";
$schema .= "-- Migraciones aplicadas\n";
$schema .= "-- ---------------------------------------------------------------------\n\n";
$schema .= insertStatements($pdo, 'migrations', '', '`batch`, `migration`')
    ?: "-- La tabla `migrations` está vacía: ejecuta `php artisan migrate`.\n\n";

$schema .= "-- ---------------------------------------------------------------------\n";
$schema .= "-- Catálogos base (equivalentes a los seeders de Laravel)\n";
$schema .= "-- ---------------------------------------------------------------------\n\n";

foreach (['roles', 'permissions', 'permission_role', 'schedules', 'schedule_days', 'payroll_settings'] as $table) {
    $schema .= insertStatements($pdo, $table);
}

$schema .= "-- Usuario administrador ({$adminEmail})\n";
$schema .= insertStatements($pdo, 'users', '`email` = '.$pdo->quote($adminEmail))
    ?: "-- No se encontró el usuario administrador: ejecuta AdminUserSeeder.\n\n";

$schema .= "SET FOREIGN_KEY_CHECKS = 1;\nSET UNIQUE_CHECKS = 1;\n";

// ---------------------------------------------------------------------------
// 02. Datos de demostración
// ---------------------------------------------------------------------------

$demoWhere = "`email` LIKE '%@demo.test'";
$demoIds = "`user_id` IN (SELECT `id` FROM `users` WHERE {$demoWhere})";

$demo = sqlHeader(
    '02. Datos de demostración (personal ficticio)',
    $database,
    $generatedAt,
    "-- Contenido:\n"
    ."--   * Colaboradores ficticios con cuentas @demo.test.\n"
    ."--   * Registros de asistencia e incidencias de las últimas semanas.\n"
    ."--   * Días festivos de ejemplo.\n"
    ."--\n"
    ."-- Importar SIEMPRE después de 01-esquema.sql y sobre una base recién creada.\n"
    ."-- Cuentas de acceso:\n"
    ."--   ana.ramirez@demo.test    / Demo1234!   (Empleado)\n"
    ."--   diana.fuentes@demo.test  / Demo1234!   (Supervisora)\n"
    ."--\n"
    ."-- Para borrar los datos de prueba:\n"
    ."--   php artisan tinker --execute=\"App\\Models\\User::where('email', 'like', '%@demo.test')->delete()\"",
);

$demo .= "-- ---------------------------------------------------------------------\n";
$demo .= "-- Personal\n";
$demo .= "-- ---------------------------------------------------------------------\n\n";
$demo .= insertStatements($pdo, 'users', $demoWhere, '`id`')
    ?: "-- Sin datos ficticios: ejecuta `php artisan db:seed --class=DemoDataSeeder`.\n\n";

$demo .= "-- ---------------------------------------------------------------------\n";
$demo .= "-- Asistencia\n";
$demo .= "-- ---------------------------------------------------------------------\n\n";
$demo .= insertStatements($pdo, 'attendance_records', $demoIds, '`date`, `user_id`');

$demo .= "-- ---------------------------------------------------------------------\n";
$demo .= "-- Incidencias y su seguimiento\n";
$demo .= "-- ---------------------------------------------------------------------\n\n";
$demo .= insertStatements($pdo, 'incidents', $demoIds, '`occurred_on`, `user_id`');
$demo .= insertStatements(
    $pdo,
    'incident_comments',
    "`incident_id` IN (SELECT `id` FROM `incidents` WHERE {$demoIds})",
    '`incident_id`',
);

$demo .= "-- ---------------------------------------------------------------------\n";
$demo .= "-- Días festivos de ejemplo\n";
$demo .= "-- ---------------------------------------------------------------------\n\n";
$demo .= insertStatements($pdo, 'holidays', '', '`date`', 'INSERT IGNORE INTO');

$demo .= "SET FOREIGN_KEY_CHECKS = 1;\nSET UNIQUE_CHECKS = 1;\n";

// ---------------------------------------------------------------------------
// Escritura de los archivos
// ---------------------------------------------------------------------------

$files = [
    $outputDir.'/01-esquema.sql' => $schema,
    $outputDir.'/02-datos-demo.sql' => $demo,
];

foreach ($files as $path => $contents) {
    if (file_put_contents($path, $contents) === false) {
        fwrite(STDERR, "No se pudo escribir {$path}.\n");
        exit(1);
    }

    $lines = substr_count($contents, "\n");
    echo 'Escrito database/sql/'.basename($path)." ({$lines} líneas)\n";
}

echo "\nListo. Importa primero 01-esquema.sql y después 02-datos-demo.sql.\n";
