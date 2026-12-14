<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\Schedule;
use App\Models\User;
use Illuminate\Database\Seeder;

class AdminUserSeeder extends Seeder
{
    /**
     * Create or update the administrative user.
     */
    public function run(): void
    {
        $user = User::updateOrCreate(
            ['email' => config('admin.email')],
            [
                'name' => config('admin.name'),
                'password' => config('admin.password'),
                'email_verified_at' => now(),
                'employee_number' => 'ADMIN-001',
                'hire_date' => now()->toDateString(),
                'position' => 'Administrador del sistema',
                'schedule_id' => Schedule::orderBy('start_time')->value('id'),
                'status' => User::STATUS_ACTIVE,
                'has_system_access' => true,
                'role_id' => Role::where('slug', 'admin')->value('id'),
            ],
        );

        $this->command?->info("Usuario administrador disponible: {$user->email}");
    }
}
