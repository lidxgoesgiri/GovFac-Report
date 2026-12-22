<?php

namespace App\Modules\Shared\Tests\Feature;

use App\Modules\Auth\Models\User;
use App\Modules\Shared\Support\ApplicationInsights;
use App\Providers\AppServiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use RuntimeException;
use Tests\TestCase;

class ApplicationInsightsTest extends TestCase
{
    use RefreshDatabase;

    private function enable(): void
    {
        config(['services.application_insights.connection_string' => 'InstrumentationKey=kunci-uji;IngestionEndpoint=https://insights.test/;LiveEndpoint=https://live.test/']);
        (new AppServiceProvider($this->app))->boot();
    }

    public function test_nothing_is_sent_without_a_connection_string(): void
    {
        Http::fake();
        config(['services.application_insights.connection_string' => null]);
        (new AppServiceProvider($this->app))->boot();

        $this->getJson('/api/v1/auth/me')->assertUnauthorized();
        report(new RuntimeException('Gagal'));

        Http::assertNothingSent();
    }

    public function test_an_error_is_sent_without_contact_data(): void
    {
        Http::fake();
        $this->enable();

        report(new RuntimeException('Akun budi@contoh.id dengan nomor +62 812-3456-7890 gagal diproses'));

        Http::assertSent(function (Request $request): bool {
            $error = $request['data']['baseData']['exceptions'][0];

            return $request->url() === 'https://insights.test/v2.1/track'
                && $request['iKey'] === 'kunci-uji'
                && $request['data']['baseType'] === 'ExceptionData'
                && $error['typeName'] === RuntimeException::class
                && $error['message'] === 'Akun [email] dengan nomor [nomor] gagal diproses';
        });
    }

    public function test_a_request_is_sent_with_its_route_pattern_and_result(): void
    {
        Http::fake();
        $this->enable();

        $this->actingAs(User::factory()->create(), 'api')->getJson('/api/v1/reports/987654?q=rahasia')->assertNotFound();

        Http::assertSent(fn (Request $request): bool => $request['data']['baseType'] === 'RequestData'
            && $request['data']['baseData']['name'] === 'GET /api/v1/reports/{id}'
            && $request['data']['baseData']['responseCode'] === '404'
            && $request['data']['baseData']['success'] === true
            && preg_match('/^\d{2}:\d{2}:\d{2}\.\d{6}$/', $request['data']['baseData']['duration']) === 1
            && ! str_contains($request->body(), 'rahasia')
            && ! str_contains($request->body(), '987654'));
    }

    public function test_the_health_check_is_not_recorded(): void
    {
        Http::fake();
        $this->enable();

        $this->get('/up')->assertOk();

        Http::assertNothingSent();
    }

    public function test_a_broken_monitoring_service_does_not_break_the_application(): void
    {
        Http::fake(fn () => throw new ConnectionException('Azure tidak menjawab'));
        $this->enable();
        Route::get('/uji-pemantauan', fn () => 'ok');

        $this->get('/uji-pemantauan')->assertOk()->assertSee('ok');
        app(ApplicationInsights::class)->exception(new RuntimeException('Gagal'));
    }
}
