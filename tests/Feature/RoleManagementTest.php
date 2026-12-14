<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RoleManagementTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed(RoleSeeder::class);

        $this->admin = User::factory()->admin()->create([
            'status' => User::STATUS_ACTIVE,
            'has_system_access' => true,
        ]);

        $this->actingAs($this->admin);
    }

    /**
     * @return array<string, mixed>
     */
    protected function islandProps(string $html): array
    {
        preg_match('/data-vue-component="roles-module"\s+data-props="([^"]*)"/', $html, $matches);

        $this->assertNotEmpty($matches[1] ?? null, 'La página de roles no expone props para Vue.');

        $props = json_decode(html_entity_decode($matches[1], ENT_QUOTES), associative: true);

        $this->assertIsArray($props);

        return $props;
    }

    public function test_roles_page_mounts_the_island_with_roles_and_permissions(): void
    {
        $props = $this->islandProps($this->get('/roles-permisos')->assertOk()->getContent());

        $this->assertCount(3, $props['roles']);
        $this->assertCount(Permission::count(), $props['permissions']);
        $this->assertNotEmpty($props['modules']);
        $this->assertSame(3, $props['stats']['roles']);
        $this->assertSame(route('roles.store'), $props['storeUrl']);
        $this->assertSame(route('roles.permissions.store'), $props['permissionStoreUrl']);

        $admin = collect($props['roles'])->firstWhere('slug', 'admin');

        $this->assertTrue($admin['is_admin']);
        $this->assertCount(Permission::count(), $admin['permission_keys']);
        $this->assertArrayHasKey('update_url', $admin);
    }

    public function test_a_role_can_be_created_with_permissions(): void
    {
        $response = $this->postJson('/roles-permisos', [
            'name' => 'Recursos Humanos',
            'description' => 'Alta y control del personal.',
            'permissions' => ['users.view', 'incidents.view'],
        ]);

        $response->assertCreated();

        $role = Role::where('slug', 'recursos-humanos')->firstOrFail();

        $this->assertSame('Recursos Humanos', $role->name);
        $this->assertSame(2, $role->permissions()->count());

        $saved = collect($response->json('roles'))->firstWhere('slug', 'recursos-humanos');

        $this->assertSame(2, $saved['permissions_count']);
        $this->assertEqualsCanonicalizing(['users.view', 'incidents.view'], $saved['permission_keys']);
    }

    public function test_the_role_name_must_be_unique(): void
    {
        $this->postJson('/roles-permisos', [
            'name' => 'Administrador',
            'permissions' => [],
        ])->assertUnprocessable()->assertJsonValidationErrors('name');
    }

    public function test_an_unknown_permission_key_is_rejected(): void
    {
        $this->postJson('/roles-permisos', [
            'name' => 'Auditor',
            'permissions' => ['users.unknown'],
        ])->assertUnprocessable()->assertJsonValidationErrors('permissions.0');
    }

    public function test_a_role_permissions_can_be_updated(): void
    {
        $role = Role::create([
            'name' => 'Auditor',
            'slug' => 'auditor',
            'description' => null,
        ]);
        $role->syncPermissions(['users.view', 'incidents.view', 'schedules.view']);

        $response = $this->putJson("/roles-permisos/{$role->id}", [
            'name' => 'Auditor interno',
            'description' => 'Solo consulta.',
            'permissions' => ['users.view'],
        ]);

        $response->assertOk();

        $this->assertSame('Auditor interno', $role->fresh()->name);
        $this->assertSame(['users.view'], $role->fresh()->permissionKeys());
    }

    public function test_the_admin_role_always_keeps_every_permission(): void
    {
        $adminRole = Role::where('slug', 'admin')->firstOrFail();

        $this->putJson("/roles-permisos/{$adminRole->id}", [
            'name' => 'Administrador general',
            'description' => 'Control total.',
            'permissions' => ['users.view'],
        ])->assertOk();

        $this->assertSame('Administrador general', $adminRole->fresh()->name);
        $this->assertCount(Permission::count(), $adminRole->fresh()->permissionKeys());
    }

    public function test_a_role_without_users_can_be_deleted(): void
    {
        $role = Role::create(['name' => 'Temporal', 'slug' => 'temporal']);
        $role->syncPermissions(['users.view']);

        $this->deleteJson("/roles-permisos/{$role->id}")
            ->assertOk()
            ->assertJsonPath('deleted_id', $role->id);

        $this->assertDatabaseMissing('roles', ['id' => $role->id]);
        $this->assertDatabaseMissing('permission_role', ['role_id' => $role->id]);
    }

    public function test_a_role_with_assigned_users_cannot_be_deleted(): void
    {
        $role = Role::where('slug', 'empleado')->firstOrFail();

        User::factory()->create([
            'role_id' => $role->id,
            'status' => User::STATUS_ACTIVE,
            'has_system_access' => false,
            'email' => null,
            'password' => null,
        ]);

        $this->deleteJson("/roles-permisos/{$role->id}")
            ->assertUnprocessable()
            ->assertJsonPath('message', 'No puedes eliminar un rol con usuarios asignados. Reasigna primero a esos usuarios.');

        $this->assertDatabaseHas('roles', ['id' => $role->id]);
    }

    public function test_the_admin_role_cannot_be_deleted(): void
    {
        $adminRole = Role::where('slug', 'admin')->firstOrFail();

        $this->deleteJson("/roles-permisos/{$adminRole->id}")
            ->assertUnprocessable()
            ->assertJsonPath('message', 'El rol Administrador no se puede eliminar.');

        $this->assertDatabaseHas('roles', ['id' => $adminRole->id]);
    }

    public function test_a_permission_can_be_created(): void
    {
        $response = $this->postJson('/roles-permisos/permisos', [
            'name' => 'Exportar reportes',
            'module' => 'incidents',
            'description' => 'Descargar reportes de incidencias.',
        ]);

        $response->assertCreated();

        $this->assertDatabaseHas('permissions', [
            'key' => 'incidents.exportar-reportes',
            'name' => 'Exportar reportes',
            'module' => 'incidents',
        ]);

        $this->assertTrue(
            collect($response->json('permissions'))->contains(fn (array $row) => $row['key'] === 'incidents.exportar-reportes'),
        );
    }

    public function test_permission_names_are_unique_per_module(): void
    {
        Permission::create([
            'key' => 'general.aviso',
            'name' => 'Emitir avisos',
            'module' => 'general',
        ]);

        $this->postJson('/roles-permisos/permisos', [
            'name' => 'Emitir avisos',
            'module' => 'general',
        ])->assertUnprocessable()->assertJsonValidationErrors('name');
    }

    public function test_a_permission_can_be_updated_and_keeps_its_assignments(): void
    {
        $permission = Permission::create([
            'key' => 'incidents.exportar',
            'name' => 'Exportar',
            'module' => 'incidents',
        ]);

        $role = Role::where('slug', 'supervisor')->firstOrFail();
        $role->permissions()->attach($permission->id);

        $this->putJson("/roles-permisos/permisos/{$permission->id}", [
            'name' => 'Exportar asistencias',
            'module' => 'incidents',
            'description' => 'Genera archivos de asistencia.',
        ])->assertOk();

        $this->assertDatabaseHas('permissions', [
            'id' => $permission->id,
            'key' => 'incidents.exportar-asistencias',
            'name' => 'Exportar asistencias',
        ]);
        $this->assertTrue($role->fresh()->permissions->contains('id', $permission->id));
    }

    public function test_a_permission_can_be_deleted_and_is_removed_from_roles(): void
    {
        $permission = Permission::create([
            'key' => 'general.prueba',
            'name' => 'Permiso de prueba',
            'module' => 'general',
        ]);

        $role = Role::where('slug', 'supervisor')->firstOrFail();
        $role->permissions()->attach($permission->id);
        $before = $role->permissions()->count();

        $this->deleteJson("/roles-permisos/permisos/{$permission->id}")
            ->assertOk()
            ->assertJsonPath('deleted_id', $permission->id);

        $this->assertDatabaseMissing('permissions', ['id' => $permission->id]);
        $this->assertDatabaseMissing('permission_role', ['permission_id' => $permission->id]);
        $this->assertSame($before - 1, $role->fresh()->permissions()->count());
    }
}
