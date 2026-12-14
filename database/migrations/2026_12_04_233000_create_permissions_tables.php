<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->string('name', 80);
            $table->string('module', 40);
            $table->string('description')->nullable();
            $table->timestamps();

            $table->index('module');
        });

        Schema::create('permission_role', function (Blueprint $table) {
            $table->id();
            $table->foreignId('role_id')->constrained()->cascadeOnDelete();
            $table->foreignId('permission_id')->constrained()->cascadeOnDelete();

            $table->unique(['role_id', 'permission_id']);
        });

        $now = now();

        $permissions = [
            ['users.view', 'Ver usuarios', 'users', 'Consultar el directorio del personal y sus fichas.'],
            ['users.create', 'Crear usuarios', 'users', 'Dar de alta nuevas cuentas de personal.'],
            ['users.edit', 'Editar usuarios', 'users', 'Modificar datos, horarios y accesos del personal.'],
            ['users.delete', 'Eliminar usuarios', 'users', 'Dar de baja cuentas del personal.'],
            ['incidents.view', 'Ver incidencias', 'incidents', 'Consultar incidencias y registros de asistencia.'],
            ['incidents.manage', 'Registrar incidencias', 'incidents', 'Capturar, editar y dar seguimiento a incidencias.'],
            ['incidents.delete', 'Eliminar incidencias', 'incidents', 'Eliminar incidencias y registros de asistencia.'],
            ['schedules.view', 'Ver horarios', 'schedules', 'Consultar los horarios del personal.'],
            ['schedules.manage', 'Administrar horarios', 'schedules', 'Crear, editar y eliminar horarios.'],
            ['holidays.view', 'Ver días festivos', 'holidays', 'Consultar el calendario de días festivos.'],
            ['holidays.manage', 'Administrar días festivos', 'holidays', 'Crear, editar e importar días festivos.'],
            ['roles.view', 'Ver roles y permisos', 'roles', 'Consultar roles, permisos y sus asignaciones.'],
            ['roles.manage', 'Administrar roles y permisos', 'roles', 'Crear roles y permisos, y asignarlos.'],
        ];

        DB::table('permissions')->insert(array_map(fn (array $permission): array => [
            'key' => $permission[0],
            'name' => $permission[1],
            'module' => $permission[2],
            'description' => $permission[3],
            'created_at' => $now,
            'updated_at' => $now,
        ], $permissions));
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('permission_role');
        Schema::dropIfExists('permissions');
    }
};
