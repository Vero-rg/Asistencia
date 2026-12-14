<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

class RoleSeeder extends Seeder
{
    /**
     * Roles available in the attendance system.
     */
    public function run(): void
    {
        $roles = [
            ['name' => 'Administrador', 'slug' => 'admin', 'description' => 'Control total del sistema y de todos los módulos.'],
            ['name' => 'Supervisor', 'slug' => 'supervisor', 'description' => 'Consulta de registros y gestión del personal a su cargo.'],
            ['name' => 'Empleado', 'slug' => 'empleado', 'description' => 'Acceso a su propio registro de asistencia.'],
        ];

        $created = [];

        foreach ($roles as $role) {
            $created[$role['slug']] = Role::updateOrCreate(['slug' => $role['slug']], $role);
        }

        $allPermissions = Permission::query()->pluck('id')->all();

        if ($allPermissions === []) {
            return;
        }

        $managerPermissions = Permission::query()
            ->whereIn('key', [
                'users.view',
                'users.edit',
                'incidents.view',
                'incidents.manage',
                'schedules.view',
                'schedules.manage',
                'holidays.view',
                'holidays.manage',
            ])
            ->pluck('id')
            ->all();

        // El rol de empleado solo usa el reloj de asistencia; no entra a los
        // módulos administrativos ni consulta registros de otras personas.
        $employeePermissions = [];

        $created['admin']->permissions()->sync($allPermissions);
        $created['supervisor']->permissions()->sync($managerPermissions);
        $created['empleado']->permissions()->sync($employeePermissions);
    }
}
