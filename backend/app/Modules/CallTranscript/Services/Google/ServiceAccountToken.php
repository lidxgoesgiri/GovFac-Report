<?php

namespace App\Modules\CallTranscript\Services\Google;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Access token of the service account that reads the recordings folder (OAuth JWT bearer flow).
 * The folder is the only thing shared with that account, so the token reaches nothing else.
 */
class ServiceAccountToken
{
    public const SCOPE = 'https://www.googleapis.com/auth/drive';

    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';

    public function get(): string
    {
        // Tokens live one hour; renewing after 50 minutes keeps a margin.
        return Cache::remember('google:service-account-token', now()->addMinutes(50), function (): string {
            $key = $this->credentials();
            $now = time();

            return Http::asForm()->post(self::TOKEN_URL, [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $this->assertion([
                    'iss' => $key['client_email'],
                    'scope' => self::SCOPE,
                    'aud' => self::TOKEN_URL,
                    'iat' => $now,
                    'exp' => $now + 3600,
                ], $key['private_key']),
            ])->throw()->json('access_token');
        });
    }

    /**
     * @return array{client_email: string, private_key: string}
     */
    private function credentials(): array
    {
        $path = (string) config('services.drive.credentials');
        $key = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;

        if (! is_array($key) || ! isset($key['client_email'], $key['private_key'])) {
            throw new RuntimeException('Kunci service account Google tidak ditemukan atau tidak valid (GOOGLE_SERVICE_ACCOUNT_JSON).');
        }

        return $key;
    }

    /**
     * @param  array<string, string|int>  $claims
     */
    private function assertion(array $claims, string $privateKey): string
    {
        $unsigned = self::base64Url((string) json_encode(['alg' => 'RS256', 'typ' => 'JWT']))
            .'.'.self::base64Url((string) json_encode($claims));

        if (! openssl_sign($unsigned, $signature, $privateKey, OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('Gagal menandatangani token service account Google.');
        }

        return $unsigned.'.'.self::base64Url($signature);
    }

    private static function base64Url(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
