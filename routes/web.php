<?php

use App\Http\Controllers\AttendanceClockController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\HolidayController;
use App\Http\Controllers\IncidentController;
use App\Http\Controllers\KioskController;
use App\Http\Controllers\RoleController;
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

    Route::get('usuarios', [UserController::class, 'index'])->name('users.index');
    Route::get('usuarios/crear', [UserController::class, 'create'])->name('users.create');
    Route::post('usuarios', [UserController::class, 'store'])->name('users.store');
    Route::get('usuarios/{user}/editar', [UserController::class, 'edit'])->name('users.edit')->whereNumber('user');
    Route::get('usuarios/{user}', [UserController::class, 'show'])->name('users.show')->whereNumber('user');
    Route::put('usuarios/{user}', [UserController::class, 'update'])->name('users.update');
    Route::delete('usuarios/{user}', [UserController::class, 'destroy'])->name('users.destroy');
    Route::prefix('incidencias')->name('incidents.')->group(function () {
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
        Route::put('configuracion', [IncidentController::class, 'updateSettings'])->name('settings.update');
        Route::patch('{incident}/estado', [IncidentController::class, 'updateStatus'])->name('status.update')->whereNumber('incident');
        Route::post('{incident}/comentarios', [IncidentController::class, 'storeComment'])->name('comments.store')->whereNumber('incident');
        Route::delete('comentarios/{comment}', [IncidentController::class, 'destroyComment'])->name('comments.destroy')->whereNumber('comment');
        Route::post('asistencia', [IncidentController::class, 'storeAttendance'])->name('attendance.store');
        Route::put('asistencia/{record}', [IncidentController::class, 'updateAttendance'])->name('attendance.update')->whereNumber('record');
        Route::delete('asistencia/{record}', [IncidentController::class, 'destroyAttendance'])->name('attendance.destroy')->whereNumber('record');
        Route::patch('asistencia/{record}/retardo', [IncidentController::class, 'updateLate'])->name('attendance.late')->whereNumber('record');
        Route::post('/', [IncidentController::class, 'store'])->name('store');
        Route::put('{incident}', [IncidentController::class, 'update'])->name('update')->whereNumber('incident');
        Route::delete('{incident}', [IncidentController::class, 'destroy'])->name('destroy')->whereNumber('incident');
    });
    Route::get('horarios', [StaffScheduleController::class, 'index'])->name('schedules.index');
    Route::post('horarios', [StaffScheduleController::class, 'store'])->name('schedules.store');
    Route::put('horarios/{schedule}', [StaffScheduleController::class, 'update'])->name('schedules.update')->whereNumber('schedule');
    Route::delete('horarios/{schedule}', [StaffScheduleController::class, 'destroy'])->name('schedules.destroy')->whereNumber('schedule');
    Route::prefix('dias-festivos')->name('holidays.')->group(function () {
        Route::get('/', [HolidayController::class, 'index'])->name('index');
        Route::get('federales', [HolidayController::class, 'federalPreview'])->name('federal.preview');
        Route::post('importar', [HolidayController::class, 'import'])->name('import');
        Route::post('/', [HolidayController::class, 'store'])->name('store');
        Route::put('{holiday}', [HolidayController::class, 'update'])->name('update')->whereNumber('holiday');
        Route::delete('{holiday}', [HolidayController::class, 'destroy'])->name('destroy')->whereNumber('holiday');
    });
    Route::prefix('roles-permisos')->name('roles.')->group(function () {
        Route::get('/', [RoleController::class, 'index'])->name('index');
        Route::post('/', [RoleController::class, 'store'])->name('store');
        Route::post('permisos', [RoleController::class, 'storePermission'])->name('permissions.store');
        Route::put('permisos/{permission}', [RoleController::class, 'updatePermission'])->name('permissions.update')->whereNumber('permission');
        Route::delete('permisos/{permission}', [RoleController::class, 'destroyPermission'])->name('permissions.destroy')->whereNumber('permission');
        Route::put('{role}', [RoleController::class, 'update'])->name('update')->whereNumber('role');
        Route::delete('{role}', [RoleController::class, 'destroy'])->name('destroy')->whereNumber('role');
    });
});
