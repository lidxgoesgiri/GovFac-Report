<?php

namespace App\Modules\Auth\Tests\Feature;

use App\Modules\Auth\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Sesi pada deploy lintas domain (frontend Vercel, API Azure).
 *
 * Frontend tidak bisa membaca cookie XSRF-TOKEN milik domain API, jadi nilainya
 * hanya ada di memori dan hilang saat halaman dimuat ulang. Tes ini memastikan
 * pengguna tetap bisa memulihkan sesi atau masuk lagi dalam keadaan itu.
 */
class CrossSiteSessionTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'rahasia-123';

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, string>  $cookies
     * @param  array<string, string>  $headers
     */
    private function api(string $method, string $uri, array $data = [], array $cookies = [], array $headers = []): TestResponse
    {
        $this->app['auth']->forgetGuards();
        $this->app['tymon.jwt']->unsetToken();

        $server = $this->transformHeadersToServerVars($headers + [
            'Accept' => 'application/json',
            'Content-Type' => 'application/json',
        ]);

        return $this->call($method, '/api/v1'.$uri, [], $cookies, [], $server, $data === [] ? null : json_encode($data));
    }

    /**
     * @return array{access_token: string, 'XSRF-TOKEN': string}
     */
    private function cookiesFrom(TestResponse $response): array
    {
        return [
            'access_token' => (string) $response->getCookie('access_token', false)?->getValue(),
            'XSRF-TOKEN' => (string) $response->getCookie('XSRF-TOKEN', false)?->getValue(),
        ];
    }

    private function user(): User
    {
        return User::factory()->create(['email' => 'budi@example.com', 'password' => self::PASSWORD]);
    }

    /**
     * @return array{access_token: string, 'XSRF-TOKEN': string}
     */
    private function expiredSession(): array
    {
        $login = $this->api('POST', '/auth/login', ['email' => 'budi@example.com', 'password' => self::PASSWORD]);
        $login->assertOk();

        $this->travel(16)->minutes();

        return $this->cookiesFrom($login);
    }

    public function test_an_expired_session_shares_its_xsrf_token_so_the_client_can_refresh(): void
    {
        $this->user();
        $cookies = $this->expiredSession();

        $me = $this->api('GET', '/auth/me', cookies: $cookies);

        $me->assertUnauthorized()->assertHeader('X-XSRF-TOKEN', $cookies['XSRF-TOKEN']);

        $this->api('POST', '/auth/refresh', cookies: $cookies, headers: ['X-XSRF-TOKEN' => $me->headers->get('X-XSRF-TOKEN')])
            ->assertOk()
            ->assertJsonPath('data.user.email', 'budi@example.com');
    }

    public function test_a_stale_session_cookie_does_not_block_logging_in_again(): void
    {
        $this->user();
        $stale = $this->expiredSession();

        $response = $this->api('POST', '/auth/login', ['email' => 'budi@example.com', 'password' => self::PASSWORD], $stale);

        $response->assertOk();
        $fresh = $this->cookiesFrom($response);
        $this->assertNotSame($stale['XSRF-TOKEN'], $fresh['XSRF-TOKEN']);
        $response->assertHeader('X-XSRF-TOKEN', $fresh['XSRF-TOKEN']);
    }

    public function test_a_stale_session_cookie_does_not_block_registering(): void
    {
        $this->user();
        $stale = $this->expiredSession();

        $this->api('POST', '/auth/register', [
            'name' => 'Siti',
            'email' => 'siti@example.com',
            'password' => self::PASSWORD,
            'password_confirmation' => self::PASSWORD,
        ], $stale)->assertCreated();
    }

    public function test_logout_does_not_hand_back_the_token_it_clears(): void
    {
        $this->user();
        $login = $this->api('POST', '/auth/login', ['email' => 'budi@example.com', 'password' => self::PASSWORD]);
        $cookies = $this->cookiesFrom($login);

        $response = $this->api('POST', '/auth/logout', cookies: $cookies, headers: ['X-XSRF-TOKEN' => $cookies['XSRF-TOKEN']]);

        $response->assertOk()->assertHeaderMissing('X-XSRF-TOKEN');
    }

    public function test_a_guest_api_request_without_a_json_accept_header_is_unauthorized_not_an_error(): void
    {
        // Mis. alamat API dibuka langsung di tab browser.
        $this->get('/api/v1/auth/me', ['Accept' => 'text/html'])
            ->assertUnauthorized()
            ->assertJsonPath('message', 'Unauthenticated.');
    }
}
