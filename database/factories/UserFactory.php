<?php

namespace Database\Factories;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
        ];
    }

    /**
     * Indicate that the user is an active administrator with every permission.
     */
    public function admin(): static
    {
        return $this->state(function (): array {
            $role = Role::where('slug', 'admin')->first();

            if (! $role) {
                $role = Role::create([
                    'name' => 'Administrador',
                    'slug' => 'admin',
                    'description' => 'Control total del sistema y de todos los módulos.',
                ]);
            }

            $role->permissions()->sync(Permission::query()->pluck('id')->all());

            return [
                'role_id' => $role->id,
                'status' => User::STATUS_ACTIVE,
                'has_system_access' => true,
            ];
        });
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }
}
