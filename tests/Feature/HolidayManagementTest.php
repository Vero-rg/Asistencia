<?php

namespace Tests\Feature;

use App\Models\Holiday;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class HolidayManagementTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Carbon::setTestNow(Carbon::parse('2026-12-04 10:00:00'));

        $this->admin = User::factory()->admin()->create([
            'status' => User::STATUS_ACTIVE,
            'has_system_access' => true,
        ]);

        $this->actingAs($this->admin);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /**
     * @return array<string, mixed>
     */
    protected function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Día de la Independencia',
            'date' => '2026-09-16',
            'type' => Holiday::TYPE_FEDERAL,
            'notes' => null,
        ], $overrides);
    }

    /**
     * @return array<string, mixed>
     */
    protected function islandProps(string $html): array
    {
        preg_match('/data-vue-component="holidays-module"\s+data-props="([^"]*)"/', $html, $matches);

        $this->assertNotEmpty($matches[1] ?? null, 'La página de días festivos no expone props para Vue.');

        $props = json_decode(html_entity_decode($matches[1], ENT_QUOTES), associative: true);

        $this->assertIsArray($props);

        return $props;
    }

    public function test_holidays_page_mounts_the_island_with_the_configured_data(): void
    {
        Holiday::create($this->payload());

        $props = $this->islandProps($this->get('/dias-festivos')->assertOk()->getContent());

        $this->assertCount(1, $props['holidays']);
        $this->assertSame('Día de la Independencia', $props['holidays'][0]['name']);
        $this->assertSame('Federal', $props['holidays'][0]['type_label']);
        $this->assertFalse($props['holidays'][0]['is_upcoming']);
        $this->assertContains(2026, $props['yearOptions']);
        $this->assertSame(2026, $props['currentYear']);
        $this->assertNotEmpty($props['types']);
        $this->assertSame(route('holidays.store'), $props['storeUrl']);
        $this->assertSame(route('holidays.import'), $props['importUrl']);
    }

    public function test_a_holiday_can_be_created(): void
    {
        $response = $this->postJson('/dias-festivos', $this->payload([
            'name' => 'Aniversario de la empresa',
            'date' => '2026-12-20',
            'type' => Holiday::TYPE_COMPANY,
            'notes' => 'Aplica para todo el personal.',
        ]));

        $response->assertCreated()
            ->assertJsonPath('holiday.name', 'Aniversario de la empresa')
            ->assertJsonPath('holiday.type_label', 'Empresa')
            ->assertJsonPath('holiday.source', Holiday::SOURCE_MANUAL);

        $this->assertDatabaseHas('holidays', [
            'name' => 'Aniversario de la empresa',
            'type' => Holiday::TYPE_COMPANY,
        ]);
    }

    public function test_a_holiday_can_be_updated(): void
    {
        $holiday = Holiday::create($this->payload());

        $this->putJson("/dias-festivos/{$holiday->id}", $this->payload([
            'name' => 'Independencia de México',
        ]))->assertOk()->assertJsonPath('holiday.name', 'Independencia de México');

        $this->assertDatabaseHas('holidays', [
            'id' => $holiday->id,
            'name' => 'Independencia de México',
        ]);
    }

    public function test_a_holiday_can_be_deleted(): void
    {
        $holiday = Holiday::create($this->payload());

        $this->deleteJson("/dias-festivos/{$holiday->id}")
            ->assertOk()
            ->assertJsonPath('deleted_id', $holiday->id);

        $this->assertDatabaseMissing('holidays', ['id' => $holiday->id]);
    }

    public function test_the_same_name_is_rejected_on_the_same_date(): void
    {
        Holiday::create($this->payload());

        $this->postJson('/dias-festivos', $this->payload())
            ->assertUnprocessable()
            ->assertJsonValidationErrors('name');
    }

    public function test_the_same_name_is_allowed_on_a_different_date(): void
    {
        Holiday::create($this->payload());

        $this->postJson('/dias-festivos', $this->payload([
            'date' => '2027-09-16',
        ]))->assertCreated();
    }

    public function test_the_federal_preview_returns_the_exact_lft_dates(): void
    {
        $response = $this->getJson('/dias-festivos/federales?year=2027');

        $response->assertOk()->assertJsonPath('year', 2027);

        $holidays = collect($response->json('holidays'));

        $this->assertCount(7, $holidays);
        $this->assertTrue($holidays->contains(fn (array $holiday) => $holiday['date'] === '2027-02-01' && $holiday['weekday_label'] === 'Lunes'));
        $this->assertTrue($holidays->contains(fn (array $holiday) => $holiday['date'] === '2027-03-15'));
        $this->assertTrue($holidays->contains(fn (array $holiday) => $holiday['date'] === '2027-11-15'));
        $this->assertFalse($holidays->contains(fn (array $holiday) => $holiday['date'] === '2027-12-01'));
    }

    public function test_the_preview_marks_dates_that_are_already_registered(): void
    {
        Holiday::create($this->payload());

        $holidays = collect($this->getJson('/dias-festivos/federales?year=2026')->assertOk()->json('holidays'));

        $this->assertTrue($holidays->firstWhere('date', '2026-09-16')['already_registered']);
        $this->assertFalse($holidays->firstWhere('date', '2026-01-01')['already_registered']);
    }

    public function test_the_import_uses_the_public_api_and_ignores_non_public_days(): void
    {
        Http::fake([
            'date.nager.at/*' => Http::response([
                [
                    'date' => '2030-01-01',
                    'localName' => 'Año Nuevo',
                    'countryCode' => 'MX',
                    'global' => true,
                    'types' => ['Public'],
                ],
                [
                    'date' => '2030-04-19',
                    'localName' => 'Viernes Santo',
                    'countryCode' => 'MX',
                    'global' => true,
                    'types' => ['Bank', 'School', 'Authorities'],
                ],
                [
                    'date' => '2030-12-01',
                    'localName' => 'Transmisión del Poder Ejecutivo Federal',
                    'countryCode' => 'MX',
                    'global' => true,
                    'types' => ['Public'],
                ],
            ], 200),
        ]);

        $response = $this->postJson('/dias-festivos/importar', ['year' => 2030]);

        $response->assertOk()
            ->assertJsonPath('source', Holiday::SOURCE_API)
            ->assertJsonPath('source_label', 'API pública')
            ->assertJsonPath('created', 8)
            ->assertJsonPath('skipped', 0)
            ->assertJsonPath('year', 2030);

        $this->assertStringContainsString('API pública', $response->json('message'));

        $this->assertDatabaseMissing('holidays', ['date' => '2030-04-19']);
        $this->assertDatabaseHas('holidays', ['date' => '2030-01-01', 'source' => Holiday::SOURCE_API]);
        $this->assertDatabaseHas('holidays', ['date' => '2030-12-01', 'source' => Holiday::SOURCE_API]);
        $this->assertDatabaseHas('holidays', [
            'date' => '2030-02-04',
            'name' => 'Día de la Constitución',
            'source' => Holiday::SOURCE_LFT,
        ]);
    }

    public function test_the_import_falls_back_to_the_lft_when_the_api_fails(): void
    {
        Http::fake([
            'date.nager.at/*' => Http::response('Service unavailable', 503),
        ]);

        $response = $this->postJson('/dias-festivos/importar', ['year' => 2030]);

        $response->assertOk()
            ->assertJsonPath('source', Holiday::SOURCE_LFT)
            ->assertJsonPath('created', 8);

        $this->assertStringContainsString('Ley Federal del Trabajo', $response->json('message'));
        $this->assertDatabaseHas('holidays', [
            'date' => '2030-12-01',
            'name' => 'Transmisión del Poder Ejecutivo Federal',
        ]);
    }

    public function test_the_import_skips_dates_that_already_exist(): void
    {
        config(['holidays.api.enabled' => false]);

        $this->postJson('/dias-festivos/importar', ['year' => 2026])
            ->assertOk()
            ->assertJsonPath('created', 7);

        $this->postJson('/dias-festivos/importar', ['year' => 2026])
            ->assertOk()
            ->assertJsonPath('created', 0)
            ->assertJsonPath('skipped', 7);

        $this->assertDatabaseCount('holidays', 7);
    }

    public function test_the_import_year_is_required_and_valid(): void
    {
        $this->postJson('/dias-festivos/importar', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('year');

        $this->postJson('/dias-festivos/importar', ['year' => 1999])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('year');
    }
}
