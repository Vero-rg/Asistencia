<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\Schedule;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Database\Seeders\ScheduleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    protected Role $role;

    protected Schedule $schedule;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();

        $this->seed([RoleSeeder::class, ScheduleSeeder::class]);

        $this->role = Role::where('slug', 'empleado')->firstOrFail();
        $this->schedule = Schedule::firstOrFail();
    }

    /**
     * @return array<string, mixed>
     */
    protected function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Ana López',
            'employee_number' => '100',
            'hire_date' => '2026-01-15',
            'position' => 'Analista',
            'schedule_id' => $this->schedule->id,
            'status' => User::STATUS_ACTIVE,
            'has_system_access' => true,
            'email' => 'ana@asistencia.test',
            'role_id' => $this->role->id,
        ], $overrides);
    }

    protected function actingAsAdministrator(): User
    {
        $admin = User::factory()->admin()->create([
            'status' => User::STATUS_ACTIVE,
            'has_system_access' => true,
        ]);

        $this->actingAs($admin);

        return $admin;
    }

    public function test_users_page_lists_the_registered_staff(): void
    {
        User::factory()->create([
            'name' => 'Brenda Salas',
            'employee_number' => 'EMP-777',
            'hire_date' => '2025-03-01',
            'position' => 'Recepcionista',
            'schedule_id' => $this->schedule->id,
            'status' => User::STATUS_ACTIVE,
            'has_system_access' => false,
            'role_id' => null,
            'email' => null,
            'password' => null,
        ]);

        $this->actingAsAdministrator();

        $this->get('/usuarios')
            ->assertOk()
            ->assertSee('Usuarios')
            ->assertSee('data-vue-component="users-module"', false);
    }

    public function test_user_list_can_open_filtered_by_active_status(): void
    {
        $this->actingAsAdministrator();

        $this->get(route('users.index', ['estatus' => 'active']))
            ->assertOk()
            ->assertSee('data-vue-component="users-module"', false)
            ->assertSee('&quot;initialStatus&quot;:&quot;active&quot;', false);

        // Un estatus inventado se ignora en lugar de filtrar de más.
        $this->get(route('users.index', ['estatus' => 'cualquiera']))
            ->assertOk()
            ->assertSee('&quot;initialStatus&quot;:&quot;&quot;', false);
    }

    public function test_user_creation_page_renders_the_staff_form(): void
    {
        $this->actingAsAdministrator();

        $this->get(route('users.create'))
            ->assertOk()
            ->assertSee('Nuevo usuario')
            ->assertSee('name="employee_number"', false)
            ->assertSee('schedule_id', false)
            ->assertSee('name="has_system_access"', false)
            ->assertSee($this->role->name)
            ->assertSee($this->schedule->label())
            ->assertSee(route('users.store'), false);
    }

    public function test_user_creation_page_mounts_element_plus_fields(): void
    {
        $this->actingAsAdministrator();

        $response = $this->get(route('users.create'));

        $response->assertOk();

        // Fecha de ingreso, horario y rol se montan como islas de Element Plus.
        $this->assertSame(3, substr_count($response->getContent(), 'data-vue-component="el-field"'));
        $response->assertSee('el-field-island', false);
    }

    public function test_user_creation_page_requires_authentication(): void
    {
        $this->get(route('users.create'))->assertRedirect(route('login'));
    }

    public function test_user_creation_from_the_web_form_redirects_to_the_detail_sheet(): void
    {
        $this->actingAsAdministrator();

        $response = $this->post(route('users.store'), $this->payload());

        $user = User::where('email', 'ana@asistencia.test')->firstOrFail();
        $password = session('generated_password');

        $this->assertNotEmpty($password);

        $response
            ->assertRedirect(route('users.show', $user))
            ->assertSessionHas('status', 'Usuario creado correctamente.');

        $this->get(route('users.show', $user))
            ->assertOk()
            ->assertSee('Contraseña temporal generada')
            ->assertSee($password);
    }

    public function test_user_can_be_created_with_system_access_and_generated_password(): void
    {
        $this->actingAsAdministrator();

        $response = $this->postJson(route('users.store'), $this->payload());

        $response
            ->assertCreated()
            ->assertJsonStructure([
                'message',
                'generated_password',
                'user' => [
                    'id',
                    'name',
                    'employee_number',
                    'status',
                    'has_system_access',
                    'email',
                    'role_name',
                    'schedule_name',
                    'photo_url',
                    'update_url',
                    'delete_url',
                ],
            ]);

        $generatedPassword = $response->json('generated_password');

        $this->assertNotEmpty($generatedPassword);

        $user = User::where('email', 'ana@asistencia.test')->firstOrFail();

        $this->assertSame('Ana López', $user->name);
        $this->assertSame('100', $user->employee_number);
        $this->assertTrue($user->has_system_access);
        $this->assertSame($this->role->id, $user->role_id);
        $this->assertSame($this->schedule->id, $user->schedule_id);
        $this->assertNotNull($user->email_verified_at);
        $this->assertTrue(Hash::check($generatedPassword, $user->password));
    }

    public function test_user_can_be_created_without_system_access(): void
    {
        $this->actingAsAdministrator();

        $response = $this->postJson(route('users.store'), $this->payload([
            'has_system_access' => false,
            'email' => null,
            'role_id' => null,
        ]));

        $response->assertCreated()->assertJsonPath('generated_password', null);

        $user = User::where('employee_number', '100')->firstOrFail();

        $this->assertFalse($user->has_system_access);
        $this->assertNull($user->email);
        $this->assertNull($user->password);
        $this->assertNull($user->role_id);
    }

    public function test_user_creation_requires_the_basic_profile_fields(): void
    {
        $this->actingAsAdministrator();

        $this->postJson(route('users.store'), [])
            ->assertStatus(422)
            ->assertJsonValidationErrors([
                'name',
                'employee_number',
                'hire_date',
                'position',
                'schedule_id',
            ]);
    }

    public function test_user_creation_requires_email_and_role_when_access_is_enabled(): void
    {
        $this->actingAsAdministrator();

        $payload = $this->payload(['email' => null, 'role_id' => null]);

        $this->postJson(route('users.store'), $payload)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['email', 'role_id']);
    }

    public function test_employee_number_and_email_must_be_unique(): void
    {
        $this->actingAsAdministrator();

        User::factory()->create([
            'employee_number' => '100',
            'email' => 'ana@asistencia.test',
        ]);

        $this->postJson(route('users.store'), $this->payload())
            ->assertStatus(422)
            ->assertJsonValidationErrors(['employee_number', 'email']);
    }

    public function test_user_can_be_updated_without_resetting_the_password(): void
    {
        $this->actingAsAdministrator();

        $user = User::factory()->create([
            'name' => 'Luis Pérez',
            'employee_number' => '200',
            'hire_date' => '2025-05-01',
            'position' => 'Auxiliar',
            'schedule_id' => $this->schedule->id,
            'status' => User::STATUS_ACTIVE,
            'has_system_access' => true,
            'role_id' => $this->role->id,
            'email' => 'luis@asistencia.test',
        ]);

        $originalPassword = $user->password;

        $response = $this->putJson(route('users.update', $user), $this->payload([
            'name' => 'Luis Pérez Actualizado',
            'employee_number' => '201',
            'position' => 'Coordinador',
            'email' => 'luis@asistencia.test',
            'status' => User::STATUS_INACTIVE,
        ]));

        $response->assertOk()->assertJsonPath('generated_password', null);

        $user->refresh();

        $this->assertSame('Luis Pérez Actualizado', $user->name);
        $this->assertSame('201', $user->employee_number);
        $this->assertSame('Coordinador', $user->position);
        $this->assertSame(User::STATUS_INACTIVE, $user->status);
        $this->assertSame($originalPassword, $user->password);
    }

    public function test_user_password_can_be_changed_from_the_edit_form(): void
    {
        $this->actingAsAdministrator();

        $user = User::factory()->create([
            'name' => 'Luis Pérez',
            'employee_number' => '205',
            'hire_date' => '2025-05-01',
            'position' => 'Auxiliar',
            'schedule_id' => $this->schedule->id,
            'status' => User::STATUS_ACTIVE,
            'has_system_access' => true,
            'role_id' => $this->role->id,
            'email' => 'luis@asistencia.test',
        ]);

        $originalPassword = $user->password;

        $this->put(route('users.update', $user), $this->payload([
            'employee_number' => '205',
            'email' => 'luis@asistencia.test',
            'password' => 'nuevaClave123',
        ]))->assertRedirect(route('users.show', $user));

        $user->refresh();

        $this->assertNotSame($originalPassword, $user->password);
        $this->assertTrue(Hash::check('nuevaClave123', $user->password));
    }

    public function test_new_password_must_have_at_least_eight_characters(): void
    {
        $this->actingAsAdministrator();

        $user = User::factory()->create([
            'employee_number' => '206',
            'hire_date' => '2025-05-01',
            'position' => 'Auxiliar',
            'schedule_id' => $this->schedule->id,
            'status' => User::STATUS_ACTIVE,
            'has_system_access' => true,
            'role_id' => $this->role->id,
            'email' => 'corta@asistencia.test',
        ]);

        $this->putJson(route('users.update', $user), $this->payload([
            'employee_number' => '206',
            'email' => 'corta@asistencia.test',
            'password' => 'corta',
        ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['password']);
    }

    public function test_enabling_access_later_generates_a_temporary_password(): void
    {
        $this->actingAsAdministrator();

        $user = User::factory()->create([
            'employee_number' => '300',
            'hire_date' => '2025-02-01',
            'position' => 'Operativo',
            'schedule_id' => $this->schedule->id,
            'status' => User::STATUS_ACTIVE,
            'has_system_access' => false,
            'role_id' => null,
            'email' => null,
            'password' => null,
        ]);

        $response = $this->putJson(route('users.update', $user), $this->payload([
            'employee_number' => '300',
            'email' => 'operativo@asistencia.test',
        ]));

        $response->assertOk();

        $password = $response->json('generated_password');

        $this->assertNotEmpty($password);

        $user->refresh();

        $this->assertTrue($user->has_system_access);
        $this->assertSame('operativo@asistencia.test', $user->email);
        $this->assertNotNull($user->email_verified_at);
        $this->assertTrue(Hash::check($password, $user->password));
    }

    public function test_disabling_access_removes_the_login_credentials(): void
    {
        $this->actingAsAdministrator();

        $user = User::factory()->create([
            'employee_number' => '400',
            'hire_date' => '2025-02-01',
            'position' => 'Operativo',
            'schedule_id' => $this->schedule->id,
            'status' => User::STATUS_ACTIVE,
            'has_system_access' => true,
            'role_id' => $this->role->id,
            'email' => 'baja@asistencia.test',
        ]);

        $this->putJson(route('users.update', $user), $this->payload([
            'employee_number' => '400',
            'has_system_access' => false,
        ]))->assertOk();

        $user->refresh();

        $this->assertFalse($user->has_system_access);
        $this->assertNull($user->email);
        $this->assertNull($user->password);
        $this->assertNull($user->role_id);
    }

    public function test_user_cannot_disable_their_own_access(): void
    {
        $admin = $this->actingAsAdministrator();

        $this->putJson(route('users.update', $admin), $this->payload([
            'employee_number' => '9999',
            'email' => $admin->email,
            'has_system_access' => false,
        ]))
            ->assertStatus(422)
            ->assertJsonPath('message', 'No puedes quitarte el acceso al sistema ni desactivar tu propia cuenta.');
    }

    public function test_user_can_be_deleted(): void
    {
        $this->actingAsAdministrator();

        $user = User::factory()->create(['employee_number' => 'EMP-600']);

        $this->deleteJson(route('users.destroy', $user))
            ->assertOk()
            ->assertJsonPath('deleted_id', $user->id);

        $this->assertModelMissing($user);
    }

    public function test_user_cannot_delete_their_own_account(): void
    {
        $admin = $this->actingAsAdministrator();

        $this->deleteJson(route('users.destroy', $admin))->assertStatus(422);

        $this->assertModelExists($admin);
    }

    public function test_photo_is_stored_when_creating_a_user(): void
    {
        Storage::fake('public');

        $this->actingAsAdministrator();

        $response = $this->post(route('users.store'), $this->payload([
            'photo' => UploadedFile::fake()->image('avatar.jpg', 320, 320),
        ]), ['Accept' => 'application/json']);

        $response->assertCreated();

        $user = User::where('employee_number', '100')->firstOrFail();

        $this->assertNotNull($user->photo_path);
        Storage::disk('public')->assertExists($user->photo_path);
        $this->assertStringContainsString('/storage/users/', (string) $response->json('user.photo_url'));
    }

    public function test_user_detail_page_shows_the_full_staff_record(): void
    {
        $this->actingAsAdministrator();

        $user = User::factory()->create([
            'name' => 'Brenda Salas',
            'employee_number' => 'EMP-777',
            'hire_date' => '2025-03-01',
            'position' => 'Recepcionista',
            'schedule_id' => $this->schedule->id,
            'status' => User::STATUS_ACTIVE,
            'has_system_access' => true,
            'role_id' => $this->role->id,
            'email' => 'brenda@asistencia.test',
            'last_login_at' => now(),
            'last_login_ip' => '192.168.1.20',
        ]);

        $this->get(route('users.show', $user))
            ->assertOk()
            ->assertSee('Brenda Salas')
            ->assertSee('EMP-777')
            ->assertSee('Recepcionista')
            ->assertSee('01/03/2025')
            ->assertSee($this->schedule->name)
            ->assertSee($this->role->name)
            ->assertSee('brenda@asistencia.test')
            ->assertSee('192.168.1.20')
            ->assertSee('Volver al listado')
            ->assertSee('Ver detalle del horario')
            ->assertSee('Días de descanso')
            ->assertSee(route('users.show', $user), false)
            ->assertSee(route('users.edit', $user), false)
            ->assertDontSee('Seguridad de la cuenta')
            ->assertDontSee('Horario asignado');
    }

    public function test_user_edit_page_mounts_the_same_ios_form(): void
    {
        $this->actingAsAdministrator();

        $user = User::factory()->create([
            'name' => 'Carla Núñez',
            'employee_number' => 'EMP-555',
            'hire_date' => '2025-04-02',
            'position' => 'Contadora',
            'schedule_id' => $this->schedule->id,
            'status' => User::STATUS_ACTIVE,
            'has_system_access' => true,
            'role_id' => $this->role->id,
            'email' => 'carla@asistencia.test',
        ]);

        $response = $this->get(route('users.edit', $user));

        $response->assertOk();
        $response->assertSee('Editar usuario');
        $response->assertSee('Guardar cambios');
        $response->assertSee('name="employee_number"', false);
        $response->assertSee('value="Carla Núñez"', false);
        $response->assertSee('value="EMP-555"', false);
        $response->assertSee(route('users.update', $user), false);

        // La contraseña se puede reemplazar desde la edición y el bloque
        // "Al guardar" del panel lateral ya no se muestra.
        $response->assertSee('name="password"', false);
        $response->assertSee('Nueva contraseña');
        $response->assertDontSee('Al guardar');

        // La fecha, el horario y el rol se montan como islas de Element Plus.
        $this->assertSame(3, substr_count($response->getContent(), 'data-vue-component="el-field"'));
        $response->assertSee('el-field-island', false);
    }

    public function test_user_edit_page_requires_authentication(): void
    {
        $user = User::factory()->create();

        $this->get(route('users.edit', $user))->assertRedirect(route('login'));
    }

    public function test_user_can_be_updated_from_the_web_form(): void
    {
        $this->actingAsAdministrator();

        $user = User::factory()->create([
            'name' => 'Luis Pérez',
            'employee_number' => '200',
            'hire_date' => '2025-05-01',
            'position' => 'Auxiliar',
            'schedule_id' => $this->schedule->id,
            'status' => User::STATUS_ACTIVE,
            'has_system_access' => false,
            'role_id' => null,
            'email' => null,
            'password' => null,
        ]);

        $response = $this->put(route('users.update', $user), $this->payload([
            'name' => 'Luis Pérez Actualizado',
            'employee_number' => '200',
            'email' => 'luis@asistencia.test',
        ]));

        $response
            ->assertRedirect(route('users.show', $user))
            ->assertSessionHas('status', 'Usuario actualizado correctamente.');

        $generatedPassword = session('generated_password');

        $this->assertNotEmpty($generatedPassword);

        $user->refresh();

        $this->assertSame('Luis Pérez Actualizado', $user->name);
        $this->assertTrue($user->has_system_access);
        $this->assertTrue(Hash::check($generatedPassword, $user->password));
    }

    public function test_user_detail_page_reports_employees_without_system_access(): void
    {
        $this->actingAsAdministrator();

        $user = User::factory()->create([
            'employee_number' => 'EMP-888',
            'schedule_id' => $this->schedule->id,
            'status' => User::STATUS_ACTIVE,
            'has_system_access' => false,
            'role_id' => null,
            'email' => null,
            'password' => null,
        ]);

        $this->get(route('users.show', $user))
            ->assertOk()
            ->assertSee('no tiene acceso al sistema')
            ->assertSee('EMP-888');
    }

    public function test_user_detail_page_requires_authentication(): void
    {
        $user = User::factory()->create();

        $this->get(route('users.show', $user))->assertRedirect(route('login'));
    }

    public function test_user_can_be_deleted_from_the_detail_sheet(): void
    {
        $this->actingAsAdministrator();

        $user = User::factory()->create(['employee_number' => 'EMP-900']);

        $this->delete(route('users.destroy', $user))
            ->assertRedirect(route('users.index'))
            ->assertSessionHas('status', 'Usuario eliminado correctamente.');

        $this->assertModelMissing($user);
    }

    public function test_user_cannot_delete_their_own_account_from_the_detail_sheet(): void
    {
        $admin = $this->actingAsAdministrator();

        $this->from(route('users.show', $admin))
            ->delete(route('users.destroy', $admin))
            ->assertRedirect(route('users.show', $admin))
            ->assertSessionHas('error', 'No puedes eliminar tu propia cuenta.');

        $this->assertModelExists($admin);
    }

    public function test_inactive_users_cannot_log_in(): void
    {
        $user = User::factory()->create(['status' => User::STATUS_INACTIVE]);

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_users_without_system_access_cannot_log_in(): void
    {
        $user = User::factory()->create(['has_system_access' => false]);

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
    }
    public function test_employee_number_only_accepts_digits(): void
    {
        $this->actingAsAdministrator();

        $this->postJson(route('users.store'), $this->payload(['employee_number' => 'EMP-100']))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['employee_number']);
    }

    public function test_the_create_form_proposes_today_as_hire_date(): void
    {
        $this->actingAsAdministrator();

        $html = $this->get(route('users.create'))->assertOk()->getContent();

        preg_match_all('/data-vue-component="el-field"\s+data-props="([^"]*)"/', $html, $matches);

        $fields = collect($matches[1])
            ->map(fn (string $raw) => json_decode(html_entity_decode($raw, ENT_QUOTES), associative: true));

        $hireDate = $fields->firstWhere('name', 'hire_date');

        $this->assertNotNull($hireDate, 'La fecha de ingreso se monta como isla de Element Plus.');
        $this->assertSame(now()->toDateString(), $hireDate['value']);
    }
}
