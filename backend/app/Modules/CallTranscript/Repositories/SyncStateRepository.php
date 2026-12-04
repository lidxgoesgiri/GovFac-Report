<?php

namespace App\Modules\CallTranscript\Repositories;

use Illuminate\Support\Facades\DB;

/**
 * Small key-value store for poller state, such as the Drive changes cursor.
 */
class SyncStateRepository
{
    private const TABLE = 'call_sync_states';

    public function get(string $key): ?string
    {
        return DB::table(self::TABLE)->where('key', $key)->value('value');
    }

    public function put(string $key, string $value): void
    {
        DB::table(self::TABLE)->updateOrInsert(
            ['key' => $key],
            ['value' => $value, 'created_at' => now(), 'updated_at' => now()],
        );
    }
}
