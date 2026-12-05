<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_profile_page_requires_authentication(): void
    {
        $this->get('/user/profile')->assertRedirect(route('login'));
    }

    public function test_authenticated_users_can_see_the_profile_page(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/user/profile')
            ->assertOk()
            ->assertSee('Mi perfil');
    }

    public function test_profile_photo_attribute_maps_to_the_users_module_column(): void
    {
        $user = User::factory()->create(['photo_path' => null]);

        $this->assertNull($user->profile_photo_path);
        $this->assertStringStartsWith('data:image/svg+xml', $user->profile_photo_url);

        $user->forceFill(['profile_photo_path' => 'users/avatar.jpg']);

        $this->assertSame('users/avatar.jpg', $user->photo_path);
        $this->assertSame('users/avatar.jpg', $user->profile_photo_path);
    }
}
