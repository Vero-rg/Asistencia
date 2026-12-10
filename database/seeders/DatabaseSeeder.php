<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\Schedule;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([
            RoleSeeder::class,
            ScheduleSeeder::class,
            AdminUserSeeder::class,
            DemoDataSeeder::class,
        ]);

        User::firstOrCreate(
            ['email' => 'test@example.com'],
            [
                'name' => 'Test User',
                'password' => Str::password(16),
                'email_verified_at' => now(),
                'employee_number' => 'EMP-0001',
                'hire_date' => now()->toDateString(),
                'position' => 'Empleado de pruebas',
                'schedule_id' => Schedule::orderBy('start_time')->value('id'),
                'status' => User::STATUS_ACTIVE,
                'has_system_access' => true,
                'role_id' => Role::where('slug', 'empleado')->value('id'),
            ],
        );
    }
}
