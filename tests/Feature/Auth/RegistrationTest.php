<?php

namespace Tests\Feature\Auth;

use App\Enums\OrganizationRole;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPlans();
    }

    public function test_registration_screen_can_be_rendered(): void
    {
        $response = $this->get('/register');

        $response->assertStatus(200);
    }

    public function test_new_users_can_register(): void
    {
        $response = $this->post('/register', [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'organization_name' => 'Test Studio',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('dashboard', absolute: false));

        $user = User::where('email', 'test@example.com')->first();
        $organization = $user->currentOrganization;
        $this->assertNotNull($organization);
        $this->assertSame('Test Studio', $organization->name);
        $this->assertSame(OrganizationRole::Owner, $user->roleIn($organization));
        $this->assertSame(Plan::FREE, $organization->activeSubscription->plan->code);
    }

    public function test_registration_requires_an_organization_name(): void
    {
        $this->post('/register', [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertSessionHasErrors('organization_name');

        $this->assertGuest();
    }
}
