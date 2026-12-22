<?php

namespace App\Modules\CallTranscript\Tests\Feature;

use App\Modules\CallTranscript\Services\Google\ServiceAccountToken;
use App\Modules\CallTranscript\Tests\CallTranscriptTestCase as TestCase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class ServiceAccountTokenTest extends TestCase
{
    public function test_it_signs_a_jwt_with_the_service_account_key_and_caches_the_token(): void
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($key, $privateKey);
        $publicKey = openssl_pkey_get_details($key)['key'];

        $path = tempnam(sys_get_temp_dir(), 'sa');
        file_put_contents($path, json_encode(['client_email' => 'reader@project.iam.gserviceaccount.com', 'private_key' => $privateKey]));
        config(['services.drive.credentials' => $path]);

        Http::fake(['https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'ya29.token', 'expires_in' => 3600])]);

        $this->assertSame('ya29.token', app(ServiceAccountToken::class)->get());
        $this->assertSame('ya29.token', app(ServiceAccountToken::class)->get());

        Http::assertSentCount(1);
        Http::assertSent(function (Request $request) use ($publicKey) {
            [$header, $claims, $signature] = explode('.', $request['assertion']);
            $decode = fn (string $part) => base64_decode(strtr($part, '-_', '+/'));
            $payload = json_decode($decode($claims), true);

            return $request['grant_type'] === 'urn:ietf:params:oauth:grant-type:jwt-bearer'
                && openssl_verify("{$header}.{$claims}", $decode($signature), $publicKey, OPENSSL_ALGO_SHA256) === 1
                && $payload['iss'] === 'reader@project.iam.gserviceaccount.com'
                && $payload['scope'] === ServiceAccountToken::SCOPE
                && $payload['aud'] === 'https://oauth2.googleapis.com/token';
        });

        unlink($path);
    }

    /**
     * @param  array<string, mixed>  $credentials
     */
    private function useCredentials(array $credentials): void
    {
        $path = tempnam(sys_get_temp_dir(), 'sa');
        file_put_contents($path, json_encode($credentials));
        config(['services.drive.credentials' => $path]);
        $this->beforeApplicationDestroyed(fn () => unlink($path));
    }

    public function test_the_azure_server_identity_is_exchanged_without_any_key(): void
    {
        $azure = 'http://169.254.169.254/metadata/identity/oauth2/token?api-version=2018-02-01&resource=api%3A%2F%2Fhotline';
        $audience = '//iam.googleapis.com/projects/1/locations/global/workloadIdentityPools/pool/providers/azure';
        $impersonate = 'https://iamcredentials.googleapis.com/v1/projects/-/serviceAccounts/reader@project.iam.gserviceaccount.com:generateAccessToken';
        $this->useCredentials([
            'type' => 'external_account',
            'audience' => $audience,
            'subject_token_type' => 'urn:ietf:params:oauth:token-type:jwt',
            'token_url' => 'https://sts.googleapis.com/v1/token',
            'service_account_impersonation_url' => $impersonate,
            'credential_source' => [
                'url' => $azure,
                'headers' => ['Metadata' => 'true'],
                'format' => ['type' => 'json', 'subject_token_field_name' => 'access_token'],
            ],
        ]);

        Http::fake([
            'http://169.254.169.254/*' => Http::response(['access_token' => 'azure-token']),
            'https://sts.googleapis.com/v1/token' => Http::response(['access_token' => 'federated-token']),
            $impersonate => Http::response(['accessToken' => 'drive-token']),
        ]);

        $this->assertSame('drive-token', app(ServiceAccountToken::class)->get());
        $this->assertSame('drive-token', app(ServiceAccountToken::class)->get());

        Http::assertSentInOrder([
            fn (Request $request): bool => $request->url() === $azure && $request->hasHeader('Metadata', 'true'),
            fn (Request $request): bool => $request['subjectToken'] === 'azure-token' && $request['audience'] === $audience,
            fn (Request $request): bool => $request->hasHeader('Authorization', 'Bearer federated-token')
                && $request['scope'] === [ServiceAccountToken::SCOPE],
        ]);
        Http::assertSentCount(3);
    }

    public function test_incomplete_credentials_are_refused_before_any_request(): void
    {
        Http::fake();

        foreach ([['type' => 'external_account'], ['client_email' => 'reader@project.iam.gserviceaccount.com']] as $credentials) {
            $this->useCredentials($credentials);

            try {
                app(ServiceAccountToken::class)->get();
                $this->fail('Incomplete credentials were accepted.');
            } catch (RuntimeException $exception) {
                $this->assertStringContainsString('GOOGLE_SERVICE_ACCOUNT_JSON', $exception->getMessage());
            }
        }

        Http::assertNothingSent();
    }
}
