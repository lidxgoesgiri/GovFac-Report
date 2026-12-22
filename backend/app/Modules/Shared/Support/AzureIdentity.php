<?php

namespace App\Modules\Shared\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Access tokens for Azure services, issued to the VM itself. No key or password is stored anywhere.
 *
 * Only works on an Azure VM with a managed identity.
 */
class AzureIdentity
{
    private const TOKEN_URL = 'http://169.254.169.254/metadata/identity/oauth2/token';

    public function token(string $resource): string
    {
        // Azure hands out tokens with at least an hour left, or renews them itself.
        return Cache::memo()->remember("azure:token:{$resource}", now()->addMinutes(30), fn (): string => Http::withHeaders(['Metadata' => 'true'])
            ->timeout(5)
            ->retry(3, 300)
            ->get(self::TOKEN_URL, ['api-version' => '2018-02-01', 'resource' => $resource])
            ->throw()
            ->json('access_token'));
    }
}
