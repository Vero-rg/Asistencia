-- =====================================================================
-- Sistema de Asistencia — 01. Esquema de la base de datos (MySQL / MariaDB)
-- Base de datos de origen: asistencia
-- Generado: 2026-12-09 19:11 con scripts/export-mysql-sql.php
--
-- Cómo importarlo en phpMyAdmin
--   1. Selecciona la base de datos destino en la columna izquierda.
--   2. Pestaña «Importar» → «Seleccionar archivo» → este archivo .sql.
--   3. «Continuar» (no cambies la codificación: debe ser utf-8).
--
-- Contenido:
--   * Estructura (CREATE TABLE) de las 20 tablas del sistema.
--   * Filas de la tabla `migrations`: las migraciones quedan marcadas como
--     aplicadas, así `php artisan migrate` no intentará crearlas otra vez.
--   * Catálogos base: roles, permisos, horarios y usuario administrador.
--
-- Notas:
--   * Si la base destino ya tenía tablas, se eliminan y se recrean (DROP TABLE).
--   * La colación se normalizó a utf8mb4_unicode_ci para que funcione igual en
--     MySQL 5.7, MySQL 8 y MariaDB.
--   * El usuario administrador conserva la contraseña definida en el .env del
--     servidor de origen (ADMIN_EMAIL / ADMIN_PASSWORD).
-- =====================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;
SET UNIQUE_CHECKS = 0;
-- ---------------------------------------------------------------------
-- Estructura de las tablas
-- ---------------------------------------------------------------------

DROP TABLE IF EXISTS `attendance_records`;
CREATE TABLE `attendance_records` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned NOT NULL,
  `date` date NOT NULL,
  `check_in` time DEFAULT NULL,
  `meal_out` time DEFAULT NULL,
  `meal_in` time DEFAULT NULL,
  `check_out` time DEFAULT NULL,
  `locations` json DEFAULT NULL,
  `status` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'present',
  `notes` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `late_waived` tinyint(1) NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`),
  UNIQUE KEY `attendance_records_user_id_date_unique` (`user_id`,`date`),
  KEY `attendance_records_date_index` (`date`),
  CONSTRAINT `attendance_records_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `cache`;
CREATE TABLE `cache` (
  `key` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `value` mediumtext COLLATE utf8mb4_unicode_ci NOT NULL,
  `expiration` bigint NOT NULL,
  PRIMARY KEY (`key`),
  KEY `cache_expiration_index` (`expiration`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `cache_locks`;
CREATE TABLE `cache_locks` (
  `key` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `owner` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `expiration` bigint NOT NULL,
  PRIMARY KEY (`key`),
  KEY `cache_locks_expiration_index` (`expiration`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `failed_jobs`;
CREATE TABLE `failed_jobs` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `uuid` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `connection` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `queue` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `payload` longtext COLLATE utf8mb4_unicode_ci NOT NULL,
  `exception` longtext COLLATE utf8mb4_unicode_ci NOT NULL,
  `failed_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `failed_jobs_uuid_unique` (`uuid`),
  KEY `failed_jobs_connection_queue_failed_at_index` (`connection`,`queue`,`failed_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `holidays`;
CREATE TABLE `holidays` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(120) COLLATE utf8mb4_unicode_ci NOT NULL,
  `date` date NOT NULL,
  `type` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'federal',
  `source` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'manual',
  `notes` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `holidays_date_name_unique` (`date`,`name`),
  KEY `holidays_date_index` (`date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `incident_comments`;
CREATE TABLE `incident_comments` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `incident_id` bigint unsigned NOT NULL,
  `user_id` bigint unsigned DEFAULT NULL,
  `body` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `incident_comments_incident_id_foreign` (`incident_id`),
  KEY `incident_comments_user_id_foreign` (`user_id`),
  CONSTRAINT `incident_comments_incident_id_foreign` FOREIGN KEY (`incident_id`) REFERENCES `incidents` (`id`) ON DELETE CASCADE,
  CONSTRAINT `incident_comments_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `incidents`;
CREATE TABLE `incidents` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned NOT NULL,
  `type` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `occurred_on` date NOT NULL,
  `minutes` smallint unsigned DEFAULT NULL,
  `reason` text COLLATE utf8mb4_unicode_ci,
  `status` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending',
  `created_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `incidents_created_by_foreign` (`created_by`),
  KEY `incidents_user_id_occurred_on_index` (`user_id`,`occurred_on`),
  KEY `incidents_occurred_on_index` (`occurred_on`),
  CONSTRAINT `incidents_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `incidents_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `job_batches`;
CREATE TABLE `job_batches` (
  `id` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `total_jobs` int NOT NULL,
  `pending_jobs` int NOT NULL,
  `failed_jobs` int NOT NULL,
  `failed_job_ids` longtext COLLATE utf8mb4_unicode_ci NOT NULL,
  `options` mediumtext COLLATE utf8mb4_unicode_ci,
  `cancelled_at` int DEFAULT NULL,
  `created_at` int NOT NULL,
  `finished_at` int DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `jobs`;
CREATE TABLE `jobs` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `queue` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `payload` longtext COLLATE utf8mb4_unicode_ci NOT NULL,
  `attempts` smallint unsigned NOT NULL,
  `reserved_at` int unsigned DEFAULT NULL,
  `available_at` int unsigned NOT NULL,
  `created_at` int unsigned NOT NULL,
  PRIMARY KEY (`id`),
  KEY `jobs_queue_index` (`queue`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `migrations`;
CREATE TABLE `migrations` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `migration` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `batch` int NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `passkeys`;
CREATE TABLE `passkeys` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned NOT NULL,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `credential_id` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `credential` json NOT NULL,
  `last_used_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `passkeys_credential_id_unique` (`credential_id`),
  KEY `passkeys_user_id_index` (`user_id`),
  CONSTRAINT `passkeys_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `password_reset_tokens`;
CREATE TABLE `password_reset_tokens` (
  `email` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `token` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `payroll_settings`;
CREATE TABLE `payroll_settings` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `frequency` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'weekly',
  `anchor_date` date NOT NULL,
  `payment_weekday` tinyint unsigned NOT NULL DEFAULT '3',
  `tolerance_minutes` smallint unsigned NOT NULL DEFAULT '10',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `permission_role`;
CREATE TABLE `permission_role` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `role_id` bigint unsigned NOT NULL,
  `permission_id` bigint unsigned NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `permission_role_role_id_permission_id_unique` (`role_id`,`permission_id`),
  KEY `permission_role_permission_id_foreign` (`permission_id`),
  CONSTRAINT `permission_role_permission_id_foreign` FOREIGN KEY (`permission_id`) REFERENCES `permissions` (`id`) ON DELETE CASCADE,
  CONSTRAINT `permission_role_role_id_foreign` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `permissions`;
CREATE TABLE `permissions` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `key` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(80) COLLATE utf8mb4_unicode_ci NOT NULL,
  `module` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `permissions_key_unique` (`key`),
  KEY `permissions_module_index` (`module`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `roles`;
CREATE TABLE `roles` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `slug` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `roles_slug_unique` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `schedule_days`;
CREATE TABLE `schedule_days` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `schedule_id` bigint unsigned NOT NULL,
  `day_of_week` tinyint unsigned NOT NULL,
  `is_working_day` tinyint(1) NOT NULL DEFAULT '1',
  `start_time` time DEFAULT NULL,
  `end_time` time DEFAULT NULL,
  `break_minutes` smallint unsigned NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `schedule_days_schedule_id_day_of_week_unique` (`schedule_id`,`day_of_week`),
  CONSTRAINT `schedule_days_schedule_id_foreign` FOREIGN KEY (`schedule_id`) REFERENCES `schedules` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `schedules`;
CREATE TABLE `schedules` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `start_time` time NOT NULL,
  `end_time` time NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `sessions`;
CREATE TABLE `sessions` (
  `id` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `user_id` bigint unsigned DEFAULT NULL,
  `ip_address` varchar(45) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `user_agent` text COLLATE utf8mb4_unicode_ci,
  `payload` longtext COLLATE utf8mb4_unicode_ci NOT NULL,
  `last_activity` int NOT NULL,
  PRIMARY KEY (`id`),
  KEY `sessions_user_id_index` (`user_id`),
  KEY `sessions_last_activity_index` (`last_activity`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `users`;
CREATE TABLE `users` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `employee_number` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `photo_path` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `hire_date` date DEFAULT NULL,
  `position` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `schedule_id` bigint unsigned DEFAULT NULL,
  `status` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'active',
  `has_system_access` tinyint(1) NOT NULL DEFAULT '1',
  `role_id` bigint unsigned DEFAULT NULL,
  `email` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `email_verified_at` timestamp NULL DEFAULT NULL,
  `password` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `two_factor_secret` text COLLATE utf8mb4_unicode_ci,
  `two_factor_recovery_codes` text COLLATE utf8mb4_unicode_ci,
  `two_factor_confirmed_at` timestamp NULL DEFAULT NULL,
  `last_login_at` timestamp NULL DEFAULT NULL,
  `last_login_ip` varchar(45) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `remember_token` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `users_email_unique` (`email`),
  UNIQUE KEY `users_employee_number_unique` (`employee_number`),
  KEY `users_schedule_id_foreign` (`schedule_id`),
  KEY `users_role_id_foreign` (`role_id`),
  CONSTRAINT `users_role_id_foreign` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE SET NULL,
  CONSTRAINT `users_schedule_id_foreign` FOREIGN KEY (`schedule_id`) REFERENCES `schedules` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Migraciones aplicadas
-- ---------------------------------------------------------------------

INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES ('1', '0001_01_01_000000_create_users_table', '1');
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES ('2', '0001_01_01_000001_create_cache_table', '1');
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES ('3', '0001_01_01_000002_create_jobs_table', '1');
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES ('4', '2026_12_03_000000_add_last_login_at_to_users_table', '2');
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES ('5', '2026_12_04_000000_create_roles_table', '3');
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES ('6', '2026_12_04_000100_create_schedules_table', '3');
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES ('7', '2026_12_04_000200_add_profile_fields_to_users_table', '3');
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES ('8', '2026_12_04_223757_add_two_factor_columns_to_users_table', '4');
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES ('9', '2026_12_04_223758_create_passkeys_table', '4');
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES ('10', '2026_12_04_230000_create_payroll_settings_table', '5');
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES ('11', '2026_12_04_230100_create_incidents_table', '5');
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES ('12', '2026_12_04_230200_create_attendance_records_table', '5');
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES ('13', '2026_12_04_230300_create_incident_comments_table', '5');
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES ('14', '2026_12_04_231000_create_schedule_days_table', '6');
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES ('15', '2026_12_04_232000_create_holidays_table', '7');
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES ('16', '2026_12_04_233000_create_permissions_tables', '8');
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES ('17', '2026_12_05_000000_add_meal_times_to_attendance_records_table', '9');
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES ('18', '2026_12_05_124555_add_payment_weekday_to_payroll_settings_table', '10');
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES ('19', '2026_12_06_120000_add_tolerance_minutes_to_payroll_settings_table', '11');
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES ('20', '2026_12_07_100000_split_permission_and_sick_leave_incident_types', '12');
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES ('21', '2026_12_09_000000_add_late_waived_to_attendance_records_table', '13');
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES ('22', '2026_12_10_000000_add_locations_to_attendance_records_table', '14');

-- ---------------------------------------------------------------------
-- Catálogos base (equivalentes a los seeders de Laravel)
-- ---------------------------------------------------------------------

INSERT INTO `roles` (`id`, `name`, `slug`, `description`, `created_at`, `updated_at`) VALUES ('1', 'Administrador', 'admin', 'Control total del sistema y de todos los módulos.', '2026-12-04 22:22:29', '2026-12-04 22:22:29');
INSERT INTO `roles` (`id`, `name`, `slug`, `description`, `created_at`, `updated_at`) VALUES ('2', 'Supervisor', 'supervisor', 'Consulta de registros y gestión del personal a su cargo.', '2026-12-04 22:22:29', '2026-12-04 22:22:29');
INSERT INTO `roles` (`id`, `name`, `slug`, `description`, `created_at`, `updated_at`) VALUES ('3', 'Empleado', 'empleado', 'Acceso a su propio registro de asistencia.', '2026-12-04 22:22:29', '2026-12-04 22:22:29');

INSERT INTO `permissions` (`id`, `key`, `name`, `module`, `description`, `created_at`, `updated_at`) VALUES ('1', 'users.view', 'Ver usuarios', 'users', 'Consultar el directorio del personal y sus fichas.', '2026-12-04 23:53:33', '2026-12-04 23:53:33');
INSERT INTO `permissions` (`id`, `key`, `name`, `module`, `description`, `created_at`, `updated_at`) VALUES ('2', 'users.create', 'Crear usuarios', 'users', 'Dar de alta nuevas cuentas de personal.', '2026-12-04 23:53:33', '2026-12-04 23:53:33');
INSERT INTO `permissions` (`id`, `key`, `name`, `module`, `description`, `created_at`, `updated_at`) VALUES ('3', 'users.edit', 'Editar usuarios', 'users', 'Modificar datos, horarios y accesos del personal.', '2026-12-04 23:53:33', '2026-12-04 23:53:33');
INSERT INTO `permissions` (`id`, `key`, `name`, `module`, `description`, `created_at`, `updated_at`) VALUES ('4', 'users.delete', 'Eliminar usuarios', 'users', 'Dar de baja cuentas del personal.', '2026-12-04 23:53:33', '2026-12-04 23:53:33');
INSERT INTO `permissions` (`id`, `key`, `name`, `module`, `description`, `created_at`, `updated_at`) VALUES ('5', 'incidents.view', 'Ver incidencias', 'incidents', 'Consultar incidencias y registros de asistencia.', '2026-12-04 23:53:33', '2026-12-04 23:53:33');
INSERT INTO `permissions` (`id`, `key`, `name`, `module`, `description`, `created_at`, `updated_at`) VALUES ('6', 'incidents.manage', 'Registrar incidencias', 'incidents', 'Capturar, editar y dar seguimiento a incidencias.', '2026-12-04 23:53:33', '2026-12-04 23:53:33');
INSERT INTO `permissions` (`id`, `key`, `name`, `module`, `description`, `created_at`, `updated_at`) VALUES ('7', 'incidents.delete', 'Eliminar incidencias', 'incidents', 'Eliminar incidencias y registros de asistencia.', '2026-12-04 23:53:33', '2026-12-04 23:53:33');
INSERT INTO `permissions` (`id`, `key`, `name`, `module`, `description`, `created_at`, `updated_at`) VALUES ('8', 'schedules.view', 'Ver horarios', 'schedules', 'Consultar los horarios del personal.', '2026-12-04 23:53:33', '2026-12-04 23:53:33');
INSERT INTO `permissions` (`id`, `key`, `name`, `module`, `description`, `created_at`, `updated_at`) VALUES ('9', 'schedules.manage', 'Administrar horarios', 'schedules', 'Crear, editar y eliminar horarios.', '2026-12-04 23:53:33', '2026-12-04 23:53:33');
INSERT INTO `permissions` (`id`, `key`, `name`, `module`, `description`, `created_at`, `updated_at`) VALUES ('10', 'holidays.view', 'Ver días festivos', 'holidays', 'Consultar el calendario de días festivos.', '2026-12-04 23:53:33', '2026-12-04 23:53:33');
INSERT INTO `permissions` (`id`, `key`, `name`, `module`, `description`, `created_at`, `updated_at`) VALUES ('11', 'holidays.manage', 'Administrar días festivos', 'holidays', 'Crear, editar e importar días festivos.', '2026-12-04 23:53:33', '2026-12-04 23:53:33');
INSERT INTO `permissions` (`id`, `key`, `name`, `module`, `description`, `created_at`, `updated_at`) VALUES ('12', 'roles.view', 'Ver roles y permisos', 'roles', 'Consultar roles, permisos y sus asignaciones.', '2026-12-04 23:53:33', '2026-12-04 23:53:33');
INSERT INTO `permissions` (`id`, `key`, `name`, `module`, `description`, `created_at`, `updated_at`) VALUES ('13', 'roles.manage', 'Administrar roles y permisos', 'roles', 'Crear roles y permisos, y asignarlos.', '2026-12-04 23:53:33', '2026-12-04 23:53:33');

INSERT INTO `permission_role` (`id`, `role_id`, `permission_id`) VALUES ('10', '1', '1');
INSERT INTO `permission_role` (`id`, `role_id`, `permission_id`) VALUES ('11', '1', '2');
INSERT INTO `permission_role` (`id`, `role_id`, `permission_id`) VALUES ('12', '1', '3');
INSERT INTO `permission_role` (`id`, `role_id`, `permission_id`) VALUES ('13', '1', '4');
INSERT INTO `permission_role` (`id`, `role_id`, `permission_id`) VALUES ('3', '1', '5');
INSERT INTO `permission_role` (`id`, `role_id`, `permission_id`) VALUES ('4', '1', '6');
INSERT INTO `permission_role` (`id`, `role_id`, `permission_id`) VALUES ('5', '1', '7');
INSERT INTO `permission_role` (`id`, `role_id`, `permission_id`) VALUES ('8', '1', '8');
INSERT INTO `permission_role` (`id`, `role_id`, `permission_id`) VALUES ('9', '1', '9');
INSERT INTO `permission_role` (`id`, `role_id`, `permission_id`) VALUES ('1', '1', '10');
INSERT INTO `permission_role` (`id`, `role_id`, `permission_id`) VALUES ('2', '1', '11');
INSERT INTO `permission_role` (`id`, `role_id`, `permission_id`) VALUES ('6', '1', '12');
INSERT INTO `permission_role` (`id`, `role_id`, `permission_id`) VALUES ('7', '1', '13');
INSERT INTO `permission_role` (`id`, `role_id`, `permission_id`) VALUES ('21', '2', '1');
INSERT INTO `permission_role` (`id`, `role_id`, `permission_id`) VALUES ('20', '2', '3');
INSERT INTO `permission_role` (`id`, `role_id`, `permission_id`) VALUES ('17', '2', '5');
INSERT INTO `permission_role` (`id`, `role_id`, `permission_id`) VALUES ('16', '2', '6');
INSERT INTO `permission_role` (`id`, `role_id`, `permission_id`) VALUES ('19', '2', '8');
INSERT INTO `permission_role` (`id`, `role_id`, `permission_id`) VALUES ('18', '2', '9');
INSERT INTO `permission_role` (`id`, `role_id`, `permission_id`) VALUES ('15', '2', '10');
INSERT INTO `permission_role` (`id`, `role_id`, `permission_id`) VALUES ('14', '2', '11');
INSERT INTO `permission_role` (`id`, `role_id`, `permission_id`) VALUES ('23', '3', '5');
INSERT INTO `permission_role` (`id`, `role_id`, `permission_id`) VALUES ('24', '3', '8');
INSERT INTO `permission_role` (`id`, `role_id`, `permission_id`) VALUES ('22', '3', '10');

INSERT INTO `schedules` (`id`, `name`, `start_time`, `end_time`, `is_active`, `created_at`, `updated_at`) VALUES ('1', 'Matutino', '08:00:00', '16:00:00', '1', '2026-12-04 22:22:29', '2026-12-09 19:10:45');
INSERT INTO `schedules` (`id`, `name`, `start_time`, `end_time`, `is_active`, `created_at`, `updated_at`) VALUES ('2', 'Vespertino', '14:00:00', '22:00:00', '1', '2026-12-04 22:22:29', '2026-12-09 19:10:45');
INSERT INTO `schedules` (`id`, `name`, `start_time`, `end_time`, `is_active`, `created_at`, `updated_at`) VALUES ('3', 'Nocturno', '22:00:00', '06:00:00', '1', '2026-12-04 22:22:29', '2026-12-09 19:10:45');

INSERT INTO `schedule_days` (`id`, `schedule_id`, `day_of_week`, `is_working_day`, `start_time`, `end_time`, `break_minutes`, `created_at`, `updated_at`) VALUES ('1', '1', '1', '1', '08:00:00', '16:00:00', '60', '2026-12-04 23:36:07', '2026-12-09 19:10:45');
INSERT INTO `schedule_days` (`id`, `schedule_id`, `day_of_week`, `is_working_day`, `start_time`, `end_time`, `break_minutes`, `created_at`, `updated_at`) VALUES ('2', '1', '2', '1', '08:00:00', '16:00:00', '60', '2026-12-04 23:36:07', '2026-12-09 19:10:45');
INSERT INTO `schedule_days` (`id`, `schedule_id`, `day_of_week`, `is_working_day`, `start_time`, `end_time`, `break_minutes`, `created_at`, `updated_at`) VALUES ('3', '1', '3', '1', '08:00:00', '16:00:00', '60', '2026-12-04 23:36:07', '2026-12-09 19:10:45');
INSERT INTO `schedule_days` (`id`, `schedule_id`, `day_of_week`, `is_working_day`, `start_time`, `end_time`, `break_minutes`, `created_at`, `updated_at`) VALUES ('4', '1', '4', '1', '08:00:00', '16:00:00', '60', '2026-12-04 23:36:07', '2026-12-09 19:10:45');
INSERT INTO `schedule_days` (`id`, `schedule_id`, `day_of_week`, `is_working_day`, `start_time`, `end_time`, `break_minutes`, `created_at`, `updated_at`) VALUES ('5', '1', '5', '1', '08:00:00', '16:00:00', '60', '2026-12-04 23:36:07', '2026-12-09 19:10:45');
INSERT INTO `schedule_days` (`id`, `schedule_id`, `day_of_week`, `is_working_day`, `start_time`, `end_time`, `break_minutes`, `created_at`, `updated_at`) VALUES ('6', '1', '6', '0', NULL, NULL, '0', '2026-12-04 23:36:07', '2026-12-04 23:36:07');
INSERT INTO `schedule_days` (`id`, `schedule_id`, `day_of_week`, `is_working_day`, `start_time`, `end_time`, `break_minutes`, `created_at`, `updated_at`) VALUES ('7', '1', '7', '0', NULL, NULL, '0', '2026-12-04 23:36:07', '2026-12-04 23:36:07');
INSERT INTO `schedule_days` (`id`, `schedule_id`, `day_of_week`, `is_working_day`, `start_time`, `end_time`, `break_minutes`, `created_at`, `updated_at`) VALUES ('8', '2', '1', '1', '14:00:00', '22:00:00', '60', '2026-12-04 23:36:07', '2026-12-09 19:10:45');
INSERT INTO `schedule_days` (`id`, `schedule_id`, `day_of_week`, `is_working_day`, `start_time`, `end_time`, `break_minutes`, `created_at`, `updated_at`) VALUES ('9', '2', '2', '1', '14:00:00', '22:00:00', '60', '2026-12-04 23:36:07', '2026-12-09 19:10:45');
INSERT INTO `schedule_days` (`id`, `schedule_id`, `day_of_week`, `is_working_day`, `start_time`, `end_time`, `break_minutes`, `created_at`, `updated_at`) VALUES ('10', '2', '3', '1', '14:00:00', '22:00:00', '60', '2026-12-04 23:36:07', '2026-12-09 19:10:45');
INSERT INTO `schedule_days` (`id`, `schedule_id`, `day_of_week`, `is_working_day`, `start_time`, `end_time`, `break_minutes`, `created_at`, `updated_at`) VALUES ('11', '2', '4', '1', '14:00:00', '22:00:00', '60', '2026-12-04 23:36:07', '2026-12-09 19:10:45');
INSERT INTO `schedule_days` (`id`, `schedule_id`, `day_of_week`, `is_working_day`, `start_time`, `end_time`, `break_minutes`, `created_at`, `updated_at`) VALUES ('12', '2', '5', '1', '14:00:00', '22:00:00', '60', '2026-12-04 23:36:07', '2026-12-09 19:10:45');
INSERT INTO `schedule_days` (`id`, `schedule_id`, `day_of_week`, `is_working_day`, `start_time`, `end_time`, `break_minutes`, `created_at`, `updated_at`) VALUES ('13', '2', '6', '0', NULL, NULL, '0', '2026-12-04 23:36:07', '2026-12-04 23:36:07');
INSERT INTO `schedule_days` (`id`, `schedule_id`, `day_of_week`, `is_working_day`, `start_time`, `end_time`, `break_minutes`, `created_at`, `updated_at`) VALUES ('14', '2', '7', '0', NULL, NULL, '0', '2026-12-04 23:36:07', '2026-12-04 23:36:07');
INSERT INTO `schedule_days` (`id`, `schedule_id`, `day_of_week`, `is_working_day`, `start_time`, `end_time`, `break_minutes`, `created_at`, `updated_at`) VALUES ('15', '3', '1', '1', '22:00:00', '06:00:00', '60', '2026-12-04 23:36:07', '2026-12-09 19:10:45');
INSERT INTO `schedule_days` (`id`, `schedule_id`, `day_of_week`, `is_working_day`, `start_time`, `end_time`, `break_minutes`, `created_at`, `updated_at`) VALUES ('16', '3', '2', '1', '22:00:00', '06:00:00', '60', '2026-12-04 23:36:07', '2026-12-09 19:10:45');
INSERT INTO `schedule_days` (`id`, `schedule_id`, `day_of_week`, `is_working_day`, `start_time`, `end_time`, `break_minutes`, `created_at`, `updated_at`) VALUES ('17', '3', '3', '1', '22:00:00', '06:00:00', '60', '2026-12-04 23:36:07', '2026-12-09 19:10:45');
INSERT INTO `schedule_days` (`id`, `schedule_id`, `day_of_week`, `is_working_day`, `start_time`, `end_time`, `break_minutes`, `created_at`, `updated_at`) VALUES ('18', '3', '4', '1', '22:00:00', '06:00:00', '60', '2026-12-04 23:36:07', '2026-12-09 19:10:45');
INSERT INTO `schedule_days` (`id`, `schedule_id`, `day_of_week`, `is_working_day`, `start_time`, `end_time`, `break_minutes`, `created_at`, `updated_at`) VALUES ('19', '3', '5', '1', '22:00:00', '06:00:00', '60', '2026-12-04 23:36:07', '2026-12-09 19:10:45');
INSERT INTO `schedule_days` (`id`, `schedule_id`, `day_of_week`, `is_working_day`, `start_time`, `end_time`, `break_minutes`, `created_at`, `updated_at`) VALUES ('20', '3', '6', '0', NULL, NULL, '0', '2026-12-04 23:36:07', '2026-12-04 23:36:07');
INSERT INTO `schedule_days` (`id`, `schedule_id`, `day_of_week`, `is_working_day`, `start_time`, `end_time`, `break_minutes`, `created_at`, `updated_at`) VALUES ('21', '3', '7', '0', NULL, NULL, '0', '2026-12-04 23:36:07', '2026-12-04 23:36:07');

INSERT INTO `payroll_settings` (`id`, `frequency`, `anchor_date`, `payment_weekday`, `tolerance_minutes`, `created_at`, `updated_at`) VALUES ('2', 'weekly', '2026-11-23', '3', '10', '2026-12-04 23:20:00', '2026-12-09 13:37:34');

-- Usuario administrador (admin@asistencia.test)
INSERT INTO `users` (`id`, `name`, `employee_number`, `photo_path`, `hire_date`, `position`, `schedule_id`, `status`, `has_system_access`, `role_id`, `email`, `email_verified_at`, `password`, `two_factor_secret`, `two_factor_recovery_codes`, `two_factor_confirmed_at`, `last_login_at`, `last_login_ip`, `remember_token`, `created_at`, `updated_at`) VALUES ('2', 'Administrador', 'ADMIN-001', NULL, '2026-12-09', 'Administrador del sistema', '1', 'active', '1', '1', 'admin@asistencia.test', '2026-12-09 19:10:45', '$2y$12$H4/oYta7x37dYL0FI71Gz.MOcdqO2VUC5u5eq4ZbnIucslVnURkBe', NULL, NULL, NULL, '2026-12-07 16:50:40', '127.0.0.1', NULL, '2026-12-04 22:22:29', '2026-12-09 19:10:46');

SET FOREIGN_KEY_CHECKS = 1;
SET UNIQUE_CHECKS = 1;
