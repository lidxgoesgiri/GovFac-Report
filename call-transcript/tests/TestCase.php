<?php

namespace Tests;

use App\Models\User;
use App\Services\Google\ServiceAccountToken;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        // Drive, Gemini and Telegram are always faked: no test may reach a real service.
        Http::preventStrayRequests();
    }

    protected function signInAsOwner(): User
    {
        config(['calls.owner_email' => 'owner@example.com']);

        $owner = User::factory()->create(['email' => 'owner@example.com']);
        $this->actingAs($owner);

        return $owner;
    }

    protected function fakeServiceAccountToken(): void
    {
        $this->app->instance(ServiceAccountToken::class, new class extends ServiceAccountToken
        {
            public function get(): string
            {
                return 'drive-token';
            }
        });
    }
}
