<?php

namespace App\Modules\CallTranscript\Tests\Feature;

use App\Modules\CallTranscript\Services\Google\ServiceAccountToken;
use App\Modules\CallTranscript\Tests\CallTranscriptTestCase as TestCase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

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
}
