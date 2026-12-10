# Base de datos para phpMyAdmin

Estos archivos permiten levantar el sistema de asistencia en un servidor donde solo
se tiene phpMyAdmin (sin consola ni `php artisan migrate`).

| Archivo | Contenido |
| --- | --- |
| `01-esquema.sql` | Estructura de las 20 tablas, filas de `migrations` y catálogos base (roles, permisos, horarios, usuario administrador). **Obligatorio**. |
| `02-datos-demo.sql` | Personal ficticio, registros de asistencia, incidencias, comentarios y días festivos de ejemplo. **Opcional**, para que el sistema no se vea vacío durante la demostración. |

## Cómo importarlos

1. Entra a phpMyAdmin y crea la base de datos (por ejemplo `asistencia`) con
   cotejamiento `utf8mb4_unicode_ci`.
2. Selecciona esa base en la columna de la izquierda.
3. Pestaña **Importar** → **Seleccionar archivo** → `01-esquema.sql` → **Continuar**.
4. Repite con `02-datos-demo.sql` (solo si quieres los datos de demostración).

Los archivos ya incluyen `SET NAMES utf8mb4`, `SET FOREIGN_KEY_CHECKS = 0` y
`DROP TABLE IF EXISTS`, así que se pueden importar sobre una base vacía o sobre una
base que ya tenía tablas del sistema (las reemplaza). No cambies la codificación a
la hora de importar: debe ser **utf-8**.

## Cuentas de acceso

| Correo | Contraseña | Rol |
| --- | --- | --- |
| `admin@asistencia.test` | la definida en `ADMIN_PASSWORD` del `.env` del servidor de origen | Administrador |
| `ana.ramirez@demo.test` | `Demo1234!` | Empleado |
| `diana.fuentes@demo.test` | `Demo1234!` | Supervisora |

El administrador conserva el hash de contraseña del servidor de origen. Si cambió
`ADMIN_PASSWORD` después de generar el archivo, actualízalo con:

```sql
UPDATE `users` SET `password` = '<hash bcrypt nuevo>' WHERE `email` = 'admin@asistencia.test';
```

## Cómo regenerar los archivos

```sh
php artisan db:seed --class=DemoDataSeeder   # datos ficticios (idempotente)
php scripts/export-mysql-sql.php             # reescribe database/sql/*.sql
```

`DemoDataSeeder` genera las fechas alrededor de la semana en la que se ejecuta, por lo
que el volcado siempre muestra actividad reciente.

## Cómo borrar los datos de demostración

```sh
php artisan tinker --execute="App\Models\User::where('email', 'like', '%@demo.test')->delete()"
```

Los registros de asistencia, incidencias y comentarios se eliminan en cascada con las
cuentas. Los días festivos de ejemplo se quitan desde el módulo **Días festivos**.

## Notas

- La colación del esquema se normalizó a `utf8mb4_unicode_ci` para que funcione igual
  en MySQL 5.7, MySQL 8 y MariaDB.
- Las filas de `migrations` quedan marcadas como aplicadas: `php artisan migrate` no
  intentará crear las tablas otra vez.
- `02-datos-demo.sql` usa identificadores explícitos y debe importarse una sola vez.
  Si necesitas reimportarlo, vacía antes las tablas (`attendance_records`, `incidents`,
  `incident_comments` y los usuarios `%@demo.test`).
