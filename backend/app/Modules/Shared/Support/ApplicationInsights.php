<?php

namespace App\Modules\Shared\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Sends errors and request timings to Azure Application Insights. Off without a connection string.
 *
 * Azure has no PHP SDK, so we post to its ingestion API ourselves. We send route patterns instead of
 * real URLs and mask contact data, because reports and hotline calls belong to citizens.
 */
class ApplicationInsights
{
    private const TIMEOUT_SECONDS = 2;

    private const MAX_MESSAGE_LENGTH = 1000;

    private const MAX_STACK_LENGTH = 8000;

    public function enabled(): bool
    {
        return $this->setting('InstrumentationKey') !== null && $this->setting('IngestionEndpoint') !== null;
    }

    public function exception(Throwable $exception): void
    {
        $this->send('Exception', [
            'exceptions' => [[
                'typeName' => $exception::class,
                'message' => Str::limit(self::mask($exception->getMessage()), self::MAX_MESSAGE_LENGTH),
                'hasFullStack' => true,
                'stack' => Str::limit($exception->getFile().':'.$exception->getLine()."\n".$exception->getTraceAsString(), self::MAX_STACK_LENGTH),
            ]],
            'severityLevel' => 'Error',
        ]);
    }

    public function request(Request $request, Response $response, float $seconds): void
    {
        $route = $request->route()?->uri() ?? 'unknown';

        $this->send('Request', [
            'id' => Str::random(16),
            'name' => $request->method().' /'.$route,
            'duration' => sprintf('%02d:%02d:%09.6f', intdiv((int) $seconds, 3600), intdiv((int) $seconds % 3600, 60), fmod($seconds, 60)),
            'responseCode' => (string) $response->getStatusCode(),
            'success' => $response->getStatusCode() < 500,
        ]);
    }

    /**
     * Best effort: monitoring that is down must never break the application.
     *
     * @param  array<string, mixed>  $data
     */
    private function send(string $type, array $data): void
    {
        if (! $this->enabled()) {
            return;
        }

        rescue(fn () => Http::timeout(self::TIMEOUT_SECONDS)->post(rtrim($this->setting('IngestionEndpoint'), '/').'/v2.1/track', [
            'name' => "Microsoft.ApplicationInsights.{$type}",
            'time' => now()->toISOString(),
            'iKey' => $this->setting('InstrumentationKey'),
            'tags' => ['ai.cloud.role' => 'govfac-backend'],
            'data' => ['baseType' => "{$type}Data", 'baseData' => ['ver' => 2, ...$data]],
        ]), report: false);
    }

    /**
     * The connection string is a list such as "InstrumentationKey=...;IngestionEndpoint=https://...".
     */
    private function setting(string $name): ?string
    {
        foreach (explode(';', (string) config('services.application_insights.connection_string')) as $part) {
            if (str_starts_with($part, $name.'=')) {
                return substr($part, strlen($name) + 1) ?: null;
            }
        }

        return null;
    }

    private static function mask(string $text): string
    {
        return (string) preg_replace(['/[^\s@\'"(]+@[^\s@\'")]+/', '/\+?\d[\d\s-]{7,}\d/'], ['[email]', '[nomor]'], $text);
    }
}
