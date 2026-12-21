<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OnboardingTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_register_and_create_a_business(): void
    {
        $this->post('/register', [
            'name' => 'Olivia Owner',
            'email' => 'olivia@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'account_type' => 'owner',
        ])->assertRedirect(route('dashboard', absolute: false));

        $user = User::where('email', 'olivia@example.com')->firstOrFail();
        $this->assertSame('owner', $user->role);

        $this->post('/onboarding', ['name' => 'Olivia Salon', 'slug' => 'Olivia Salon'])
            ->assertRedirect(route('dashboard'));

        $user->refresh();
        $this->assertNotNull($user->business_id);
        $this->assertSame('olivia-salon', $user->business->slug);
        $this->assertDatabaseCount('availabilities', 7);
    }

    public function test_registration_cannot_request_a_privileged_role(): void
    {
        $this->post('/register', [
            'name' => 'Mallory',
            'email' => 'mallory@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'account_type' => 'super_admin',
        ])->assertSessionHasErrors('account_type');

        $this->assertDatabaseMissing('users', ['email' => 'mallory@example.com']);
    }

    public function test_default_registration_creates_a_customer(): void
    {
        $this->post('/register', [
            'name' => 'Carl Customer',
            'email' => 'carl@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ]);

        $this->assertSame('customer', User::where('email', 'carl@example.com')->firstOrFail()->role);
    }

    public function test_setup_demo_route_is_disabled_by_default(): void
    {
        $this->get('/setup-demo')->assertNotFound();
    }
}
