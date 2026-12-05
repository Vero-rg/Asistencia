<?php

namespace Tests\Feature;

use App\Models\User;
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
        $user = User::factory()->create(['name' => 'Administrador de pruebas']);

        $html = $this->actingAs($user)->get('/usuarios')->assertOk()->getContent();

        $this->assertStringContainsString('data-vue-component="users-module"', $html);

        preg_match('/data-vue-component="users-module"\s+data-props="([^"]*)"/', $html, $matches);

        $this->assertNotEmpty($matches[1] ?? null, 'La página de usuarios no expone props para Vue.');

        $props = json_decode(html_entity_decode($matches[1], ENT_QUOTES), associative: true);

        $this->assertIsArray($props);
        $this->assertSame(route('users.store'), $props['storeUrl']);
        $this->assertTrue(
            collect($props['users'])->contains(fn (array $row) => $row['name'] === 'Administrador de pruebas'),
        );
        $this->assertContains('update_url', array_keys($props['users'][0]));
        $this->assertContains('show_url', array_keys($props['users'][0]));
        $this->assertArrayHasKey('editUserId', $props);
        $this->assertArrayHasKey('roles', $props);
        $this->assertArrayHasKey('schedules', $props);
    }

    public function test_sidebar_links_to_every_module(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/dashboard')
            ->assertOk()
            ->assertSee(route('users.index'), false)
            ->assertSee(route('incidents.index'), false)
            ->assertSee(route('schedules.index'), false)
            ->assertSee(route('holidays.index'), false)
            ->assertSee(route('roles.index'), false);
    }
}
