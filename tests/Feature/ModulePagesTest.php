<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ModulePagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function moduleUrls(): array
    {
        return [
            'usuarios' => ['/usuarios'],
            'incidencias' => ['/incidencias'],
            'horarios' => ['/horarios'],
            'dias-festivos' => ['/dias-festivos'],
            'roles-permisos' => ['/roles-permisos'],
            'configuracion' => ['/configuracion'],
            'configuracion-horarios' => ['/configuracion/horarios'],
            'configuracion-dias-festivos' => ['/configuracion/dias-festivos'],
            'configuracion-roles-permisos' => ['/configuracion/roles-permisos'],
        ];
    }

    public function test_module_pages_require_authentication(): void
    {
        foreach (self::moduleUrls() as [$url]) {
            $this->get($url)->assertRedirect(route('login'));
        }
    }

    public function test_users_page_mounts_the_users_island_with_its_props(): void
    {
        $user = User::factory()->admin()->create(['name' => 'Administrador de pruebas']);

        $html = $this->actingAs($user)->get('/usuarios')->assertOk()->getContent();

        $this->assertStringContainsString('data-vue-component="users-module"', $html);

        preg_match('/data-vue-component="users-module"\s+data-props="([^"]*)"/', $html, $matches);

        $this->assertNotEmpty($matches[1] ?? null, 'La página de usuarios no expone props para Vue.');

        $props = json_decode(html_entity_decode($matches[1], ENT_QUOTES), associative: true);

        $this->assertIsArray($props);
        $this->assertSame(route('users.create'), $props['createUrl']);
        $this->assertTrue(
            collect($props['users'])->contains(fn (array $row) => $row['name'] === 'Administrador de pruebas'),
        );
        $this->assertContains('update_url', array_keys($props['users'][0]));
        $this->assertContains('show_url', array_keys($props['users'][0]));
        $this->assertContains('edit_url', array_keys($props['users'][0]));
    }

    public function test_sidebar_links_to_every_module(): void
    {
        $user = User::factory()->admin()->create();

        $this->actingAs($user)
            ->get('/dashboard')
            ->assertOk()
            ->assertSee(route('users.index'), false)
            ->assertSee(route('incidents.index'), false)
            ->assertSee('Configuraciones')
            ->assertSee('data-sidebar-submenu-trigger', false)
            ->assertSee('data-sidebar-submenu', false)
            ->assertSee('href="'.route('settings.schedules').'"', false)
            ->assertSee('href="'.route('settings.holidays').'"', false)
            ->assertSee('href="'.route('settings.roles').'"', false);
    }

    public function test_settings_submenu_opens_the_active_section(): void
    {
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)
            ->get(route('settings.holidays'))
            ->assertOk()
            ->assertSee('data-sidebar-submenu-trigger', false)
            ->assertSee('data-submenu-open="true"', false)
            ->assertSee('aria-current="page"', false);

        $html = $response->getContent();

        $this->assertSame(
            substr_count($html, 'class="sidebar-flyout"'),
            substr_count($html, 'data-submenu-open="true"'),
            'Solo el submenú de la sección actual debe iniciar desplegado.',
        );
    }

    public function test_an_employee_without_permissions_cannot_open_the_admin_modules(): void
    {
        $this->seed(RoleSeeder::class);

        $employee = User::factory()->create([
            'role_id' => Role::where('slug', 'empleado')->value('id'),
            'status' => User::STATUS_ACTIVE,
            'has_system_access' => true,
        ]);

        $this->actingAs($employee)->get('/dashboard')->assertOk();

        foreach (self::moduleUrls() as [$url]) {
            $this->actingAs($employee)->get($url)->assertForbidden();
        }

        $this->actingAs($employee)
            ->postJson(route('incidents.attendance.store'), [])
            ->assertForbidden();
    }

    public function test_settings_module_redirects_to_the_first_accessible_section(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->get(route('settings.index'))
            ->assertRedirect(route('settings.schedules'));
    }

    public function test_each_settings_section_has_its_own_page_with_its_island(): void
    {
        $admin = User::factory()->admin()->create();

        $sections = [
            'settings.schedules' => 'schedules-module',
            'settings.holidays' => 'holidays-module',
            'settings.roles' => 'roles-module',
        ];

        foreach ($sections as $routeName => $component) {
            $response = $this->actingAs($admin)
                ->get(route($routeName))
                ->assertOk()
                ->assertSee('data-vue-component="'.$component.'"', false)
                ->assertDontSee('role="tablist"', false);

            foreach (array_diff($sections, [$component]) as $other) {
                $response->assertDontSee('data-vue-component="'.$other.'"', false);
            }
        }
    }

    public function test_settings_sections_only_show_the_links_the_user_can_see(): void
    {
        $role = Role::create(['name' => 'Calendario', 'slug' => 'calendario']);
        $role->permissions()->sync(
            Permission::query()->where('key', 'holidays.view')->pluck('id')->all(),
        );

        $user = User::factory()->create([
            'role_id' => $role->id,
            'status' => User::STATUS_ACTIVE,
            'has_system_access' => true,
        ]);

        $this->actingAs($user)
            ->get(route('settings.index'))
            ->assertRedirect(route('settings.holidays'));

        $this->actingAs($user)
            ->get(route('settings.holidays'))
            ->assertOk()
            ->assertSee('data-vue-component="holidays-module"', false)
            ->assertDontSee('data-vue-component="schedules-module"', false)
            ->assertDontSee('data-vue-component="roles-module"', false)
            ->assertSee('href="'.route('settings.holidays').'"', false)
            ->assertDontSee('href="'.route('settings.schedules').'"', false)
            ->assertDontSee('href="'.route('settings.roles').'"', false);

        $this->actingAs($user)->get(route('settings.schedules'))->assertForbidden();
        $this->actingAs($user)->get(route('settings.roles'))->assertForbidden();
        $this->actingAs($user)->get('/horarios')->assertForbidden();
        $this->actingAs($user)->get('/roles-permisos')->assertForbidden();
        $this->actingAs($user)->get('/dias-festivos')->assertOk();
    }
}
