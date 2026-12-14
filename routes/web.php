<?php

use App\Http\Controllers\AttendanceClockController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\HolidayController;
use App\Http\Controllers\IncidentController;
use App\Http\Controllers\KioskController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\StaffScheduleController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

/*
 * No hay landing pública: la raíz manda al panel (si ya hay sesión) o al
 * inicio de sesión.
 */
Route::get('/', function () {
    return auth()->check()
        ? redirect()->route('dashboard')
        : redirect()->route('login');
})->name('home');

/*
 * Las rutas de autenticación (login, logout, recuperación de contraseña,
 * confirmación de contraseña y 2FA) las registra Laravel Fortify / Jetstream.
 */

/*
 * Kiosco de asistencia: la tablet de la entrada registra la jornada con el
 * número de empleado, sin sesión iniciada.
 */
Route::prefix('kiosco')->name('kiosk.')->group(function () {
    Route::get('/', [KioskController::class, 'index'])->name('index');
    Route::post('identificar', [KioskController::class, 'identify'])
        ->middleware('throttle:60,1')
        ->name('identify');
    Route::post('registro', [KioskController::class, 'store'])
        ->middleware('throttle:60,1')
        ->name('store');
});

Route::middleware('auth')->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');

    Route::prefix('asistencia')->name('attendance.')->group(function () {
        Route::get('reloj', [AttendanceClockController::class, 'show'])->name('clock.show');
        Route::post('reloj', [AttendanceClockController::class, 'store'])->name('clock.store');
    });

    Route::middleware('permission:users.view')->group(function () {
        Route::get('usuarios', [UserController::class, 'index'])->name('users.index');
        Route::get('usuarios/{user}', [UserController::class, 'show'])->name('users.show')->whereNumber('user');
    });

    Route::middleware('permission:users.create')->group(function () {
        Route::get('usuarios/crear', [UserController::class, 'create'])->name('users.create');
        Route::post('usuarios', [UserController::class, 'store'])->name('users.store');
    });

    Route::middleware('permission:users.edit')->group(function () {
        Route::get('usuarios/{user}/editar', [UserController::class, 'edit'])->name('users.edit')->whereNumber('user');
        Route::put('usuarios/{user}', [UserController::class, 'update'])->name('users.update')->whereNumber('user');
    });

    Route::middleware('permission:users.delete')->group(function () {
        Route::delete('usuarios/{user}', [UserController::class, 'destroy'])->name('users.destroy')->whereNumber('user');
    });
    Route::prefix('incidencias')->name('incidents.')->group(function () {
        Route::middleware('permission:incidents.view')->group(function () {
            Route::get('/', [IncidentController::class, 'index'])->name('index');
            Route::get('periodo/{start}/{end}', [IncidentController::class, 'showPeriod'])
                ->name('period')
                ->where(['start' => '\d{4}-\d{2}-\d{2}', 'end' => '\d{4}-\d{2}-\d{2}']);
            Route::get('periodo/{start}/{end}/datos', [IncidentController::class, 'refreshPeriod'])
                ->name('period.refresh')
                ->where(['start' => '\d{4}-\d{2}-\d{2}', 'end' => '\d{4}-\d{2}-\d{2}']);
            Route::get('periodo/{start}/{end}/recibos', [IncidentController::class, 'receipts'])
                ->name('period.recibos')
                ->where(['start' => '\d{4}-\d{2}-\d{2}', 'end' => '\d{4}-\d{2}-\d{2}']);
            Route::get('dia', [IncidentController::class, 'dayState'])->name('day');
        });

        Route::middleware('permission:incidents.manage')->group(function () {
            Route::put('configuracion', [IncidentController::class, 'updateSettings'])->name('settings.update');
            Route::patch('{incident}/estado', [IncidentController::class, 'updateStatus'])->name('status.update')->whereNumber('incident');
            Route::post('{incident}/comentarios', [IncidentController::class, 'storeComment'])->name('comments.store')->whereNumber('incident');
            Route::post('asistencia', [IncidentController::class, 'storeAttendance'])->name('attendance.store');
            Route::put('asistencia/{record}', [IncidentController::class, 'updateAttendance'])->name('attendance.update')->whereNumber('record');
            Route::patch('asistencia/{record}/retardo', [IncidentController::class, 'updateLate'])->name('attendance.late')->whereNumber('record');
            Route::post('asistencia/registro', [IncidentController::class, 'storePunch'])->name('attendance.punch.store');
            Route::put('asistencia/{record}/registro', [IncidentController::class, 'updatePunch'])->name('attendance.punch.update')->whereNumber('record');
            Route::post('/', [IncidentController::class, 'store'])->name('store');
            Route::put('{incident}', [IncidentController::class, 'update'])->name('update')->whereNumber('incident');
        });

        Route::middleware('permission:incidents.delete')->group(function () {
            Route::delete('comentarios/{comment}', [IncidentController::class, 'destroyComment'])->name('comments.destroy')->whereNumber('comment');
            Route::delete('asistencia/{record}/registro/{event}', [IncidentController::class, 'destroyPunch'])->name('attendance.punch.destroy')->whereNumber('record');
            Route::delete('asistencia/{record}', [IncidentController::class, 'destroyAttendance'])->name('attendance.destroy')->whereNumber('record');
            Route::delete('{incident}', [IncidentController::class, 'destroy'])->name('destroy')->whereNumber('incident');
        });
    });
    /*
     * Configuraciones: el menú lateral despliega sus tres secciones y cada una
     * tiene su propia vista. `/configuracion` redirige a la primera sección
     * que el usuario puede ver. Las rutas históricas (/horarios,
     * /dias-festivos, /roles-permisos) siguen disponibles.
     */
    Route::prefix('configuracion')->name('settings.')->group(function () {
        Route::get('/', [SettingsController::class, 'index'])->name('index');

        Route::middleware('permission:schedules.view')->group(function () {
            Route::get('horarios', [StaffScheduleController::class, 'index'])->name('schedules');
        });

        Route::middleware('permission:holidays.view')->group(function () {
            Route::get('dias-festivos', [HolidayController::class, 'index'])->name('holidays');
        });

        Route::middleware('permission:roles.view')->group(function () {
            Route::get('roles-permisos', [RoleController::class, 'index'])->name('roles');
        });
    });

    Route::middleware('permission:schedules.view')->group(function () {
        Route::get('horarios', [StaffScheduleController::class, 'index'])->name('schedules.index');
    });

    Route::middleware('permission:schedules.manage')->group(function () {
        Route::post('horarios', [StaffScheduleController::class, 'store'])->name('schedules.store');
        Route::put('horarios/{schedule}', [StaffScheduleController::class, 'update'])->name('schedules.update')->whereNumber('schedule');
        Route::delete('horarios/{schedule}', [StaffScheduleController::class, 'destroy'])->name('schedules.destroy')->whereNumber('schedule');
    });

    Route::prefix('dias-festivos')->name('holidays.')->group(function () {
        Route::middleware('permission:holidays.view')->group(function () {
            Route::get('/', [HolidayController::class, 'index'])->name('index');
            Route::get('federales', [HolidayController::class, 'federalPreview'])->name('federal.preview');
        });

        Route::middleware('permission:holidays.manage')->group(function () {
            Route::post('importar', [HolidayController::class, 'import'])->name('import');
            Route::post('/', [HolidayController::class, 'store'])->name('store');
            Route::put('{holiday}', [HolidayController::class, 'update'])->name('update')->whereNumber('holiday');
            Route::delete('{holiday}', [HolidayController::class, 'destroy'])->name('destroy')->whereNumber('holiday');
        });
    });

    Route::prefix('roles-permisos')->name('roles.')->group(function () {
        Route::middleware('permission:roles.view')->group(function () {
            Route::get('/', [RoleController::class, 'index'])->name('index');
        });

        Route::middleware('permission:roles.manage')->group(function () {
            Route::post('/', [RoleController::class, 'store'])->name('store');
            Route::post('permisos', [RoleController::class, 'storePermission'])->name('permissions.store');
            Route::put('permisos/{permission}', [RoleController::class, 'updatePermission'])->name('permissions.update')->whereNumber('permission');
            Route::delete('permisos/{permission}', [RoleController::class, 'destroyPermission'])->name('permissions.destroy')->whereNumber('permission');
            Route::put('{role}', [RoleController::class, 'update'])->name('update')->whereNumber('role');
            Route::delete('{role}', [RoleController::class, 'destroy'])->name('destroy')->whereNumber('role');
        });
    });
});
