<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\HolidayController;
use App\Http\Controllers\IncidentController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\StaffScheduleController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::middleware('guest')->group(function () {
    Route::get('login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('login', [AuthenticatedSessionController::class, 'store']);
});

Route::middleware('auth')->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');

    Route::get('usuarios', [UserController::class, 'index'])->name('users.index');
    Route::get('incidencias', [IncidentController::class, 'index'])->name('incidents.index');
    Route::get('horarios', [StaffScheduleController::class, 'index'])->name('schedules.index');
    Route::get('dias-festivos', [HolidayController::class, 'index'])->name('holidays.index');
    Route::get('roles-permisos', [RoleController::class, 'index'])->name('roles.index');

    Route::post('logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');
});
