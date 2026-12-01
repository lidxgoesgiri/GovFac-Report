<?php

namespace Tests\Feature;

use App\Models\Call;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_page_and_endpoint_redirects_guests_to_login(): void
    {
        $call = Call::factory()->create();

        $this->get('/')->assertRedirect('/login');
        $this->get('/calls')->assertRedirect('/login');
        $this->get("/calls/{$call->id}")->assertRedirect('/login');
        $this->get("/calls/{$call->id}/audio")->assertRedirect('/login');
        $this->get('/action-items')->assertRedirect('/login');
        $this->delete("/calls/{$call->id}")->assertRedirect('/login');
        $this->assertModelExists($call);
    }

    public function test_json_requests_without_login_get_401(): void
    {
        $this->getJson('/calls')->assertUnauthorized();
    }

    public function test_the_owner_signs_in_with_google(): void
    {
        config(['calls.owner_email' => 'Owner@Example.com']);
        $this->fakeGoogleUser('owner@example.com', verified: true);

        $this->get('/auth/google/callback')->assertRedirect('/calls');

        $this->assertAuthenticated();
        $this->assertDatabaseHas('users', ['email' => 'owner@example.com']);
    }

    public function test_any_other_google_account_is_turned_away(): void
    {
        config(['calls.owner_email' => 'owner@example.com']);
        $this->fakeGoogleUser('someone@example.com', verified: true);

        $this->get('/auth/google/callback')->assertRedirect('/login')->assertSessionHas('error');

        $this->assertGuest();
        $this->assertDatabaseCount('users', 0);
    }

    public function test_an_unverified_owner_address_is_turned_away(): void
    {
        config(['calls.owner_email' => 'owner@example.com']);
        $this->fakeGoogleUser('owner@example.com', verified: false);

        $this->get('/auth/google/callback')->assertRedirect('/login');

        $this->assertGuest();
    }

    public function test_nobody_gets_in_while_owner_email_is_not_set(): void
    {
        config(['calls.owner_email' => null]);
        $this->fakeGoogleUser('owner@example.com', verified: true);

        $this->get('/auth/google/callback')->assertRedirect('/login');

        $this->assertGuest();
    }

    private function fakeGoogleUser(string $email, bool $verified): void
    {
        $user = (new SocialiteUser)
            ->setRaw(['email' => $email, 'email_verified' => $verified])
            ->map(['id' => '1234', 'name' => 'Pemilik', 'email' => $email]);

        Socialite::shouldReceive('driver->user')->andReturn($user);
    }
}
