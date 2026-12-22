<?php

namespace App\Modules\CallTranscript\Services\Google;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Access token of the service account that reads the recordings folder.
 * The folder is the only thing shared with that account, so the token reaches nothing else.
 *
 * The credentials file is either of Google's two kinds: `external_account`, where the Azure VM proves
 * who it is and no secret is stored anywhere, or a service account key for machines without that identity.
 */
class ServiceAccountToken
{
    public const SCOPE = 'https://www.googleapis.com/auth/drive';

    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';

    /** Only allows impersonating the service account; the Drive scope is asked for in that step. */
    private const FEDERATION_SCOPE = 'https://www.googleapis.com/auth/cloud-platform';

    public function get(): string
    {
        // Tokens live one hour; renewing after 50 minutes keeps a margin.
        return Cache::remember('google:service-account-token', now()->addMinutes(50), function (): string {
            $credentials = $this->credentials();

            return ($credentials['type'] ?? null) === 'external_account'
                ? $this->fromServerIdentity($credentials)
                : $this->fromKey($credentials);
        });
    }

    /**
     * OAuth JWT bearer flow: we sign a claim with the private key.
     *
     * @param  array<string, mixed>  $key
     */
    private function fromKey(array $key): string
    {
        if (! isset($key['client_email'], $key['private_key'])) {
            throw $this->invalidCredentials();
        }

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
    }

    /**
     * Workload identity federation: the VM's own Azure token is exchanged for a Google one, which
     * may then act as the service account.
     *
     * @param  array<string, mixed>  $config
     */
    private function fromServerIdentity(array $config): string
    {
        $source = $config['credential_source'] ?? [];
        $tokenField = $source['format']['subject_token_field_name'] ?? null;

        if (! isset($config['audience'], $config['subject_token_type'], $config['token_url'], $config['service_account_impersonation_url'], $source['url'], $tokenField)) {
            throw $this->invalidCredentials();
        }

        $azureToken = Http::withHeaders($source['headers'] ?? [])->timeout(10)->get($source['url'])->throw()->json($tokenField);

        $federatedToken = Http::timeout(15)->post($config['token_url'], [
            'grantType' => 'urn:ietf:params:oauth:grant-type:token-exchange',
            'requestedTokenType' => 'urn:ietf:params:oauth:token-type:access_token',
            'audience' => $config['audience'],
            'scope' => self::FEDERATION_SCOPE,
            'subjectTokenType' => $config['subject_token_type'],
            'subjectToken' => $azureToken,
        ])->throw()->json('access_token');

        return Http::withToken($federatedToken)->timeout(15)
            ->post($config['service_account_impersonation_url'], ['scope' => [self::SCOPE]])
            ->throw()
            ->json('accessToken');
    }

    /**
     * @return array<string, mixed>
     */
    private function credentials(): array
    {
        $path = (string) config('services.drive.credentials');
        $credentials = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;

        return is_array($credentials) ? $credentials : throw $this->invalidCredentials();
    }

    private function invalidCredentials(): RuntimeException
    {
        return new RuntimeException('Kredensial Google tidak ditemukan atau tidak valid (GOOGLE_SERVICE_ACCOUNT_JSON).');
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
