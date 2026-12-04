<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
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
     * @return array<string, array{0: string, 1: string}>
     */
    public static function modulePages(): array
    {
        return [
            'usuarios' => ['/usuarios', 'Usuarios'],
            'incidencias' => ['/incidencias', 'Incidencias'],
            'horarios' => ['/horarios', 'Horarios de personal'],
            'dias-festivos' => ['/dias-festivos', 'Días festivos'],
            'roles-permisos' => ['/roles-permisos', 'Roles y permisos'],
        ];
    }

    public function test_module_pages_require_authentication(): void
    {
        foreach (self::modulePages() as [$url]) {
            $this->get($url)->assertRedirect(route('login'));
        }
    }

    #[DataProvider('modulePages')]
    public function test_authenticated_users_can_see_module_pages(string $url, string $title): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get($url)
            ->assertOk()
            ->assertSee($title)
            ->assertSee('data-vue-component="module-placeholder"', false);
    }

    #[DataProvider('modulePages')]
    public function test_module_pages_pass_valid_props_to_the_vue_island(string $url, string $title): void
    {
        $user = User::factory()->create();

        $html = $this->actingAs($user)->get($url)->assertOk()->getContent();

        preg_match('/data-props="([^"]*)"/', $html, $matches);

        $this->assertNotEmpty($matches[1] ?? null, "La página {$url} no expone props para Vue.");

        $props = json_decode(html_entity_decode($matches[1], ENT_QUOTES), associative: true);

        $this->assertIsArray($props);
        $this->assertSame($title, $props['title']);
        $this->assertNotEmpty($props['planned']);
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
