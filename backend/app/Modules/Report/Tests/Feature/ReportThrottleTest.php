<?php

namespace App\Modules\Report\Tests\Feature;

use App\Modules\Auth\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReportThrottleTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Body kosong ditolak validasi (422) sehingga tidak ada yang tersimpan, tetapi
     * throttle tetap menghitung setiap permintaan. Edit masih jalan setelah jatah
     * kirim habis karena tiap endpoint punya jatah sendiri.
     */
    public function test_eleventh_write_in_a_minute_is_throttled_per_user_and_endpoint(): void
    {
        $user = User::factory()->create();

        foreach ([['POST', '/api/v1/reports'], ['PUT', '/api/v1/reports/1']] as [$method, $uri]) {
            for ($i = 0; $i < 10; $i++) {
                $this->actingAs($user, 'api')->json($method, $uri)->assertUnprocessable();
            }

            $this->actingAs($user, 'api')->json($method, $uri)->assertTooManyRequests();
        }

        $otherUser = User::factory()->create();
        $this->actingAs($otherUser, 'api')->postJson('/api/v1/reports')->assertUnprocessable();
        $this->actingAs($otherUser, 'api')->putJson('/api/v1/reports/1')->assertUnprocessable();
    }
}
