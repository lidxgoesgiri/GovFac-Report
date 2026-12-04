<?php

namespace App\Modules\CallTranscript\Tests;

use App\Modules\Auth\Models\User;
use App\Modules\CallTranscript\Services\Google\ServiceAccountToken;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Drive, Gemini and Telegram are always faked: no call transcript test may reach a real service.
 */
abstract class CallTranscriptTestCase extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
    }

    protected function signInAsOwner(): User
    {
        config(['calls.owner_email' => 'owner@example.com']);

        $owner = User::factory()->create(['email' => 'owner@example.com']);
        $this->actingAs($owner, 'api');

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
