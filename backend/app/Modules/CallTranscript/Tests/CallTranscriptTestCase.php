<?php

namespace App\Modules\CallTranscript\Tests;

use App\Modules\Auth\Models\User;
use App\Modules\CallTranscript\Services\Google\ServiceAccountToken;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Drive and Gemini are always faked: no call transcript test may reach a real service.
 */
abstract class CallTranscriptTestCase extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
    }

    protected function signInAsAdmin(): User
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin, 'api');

        return $admin;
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
