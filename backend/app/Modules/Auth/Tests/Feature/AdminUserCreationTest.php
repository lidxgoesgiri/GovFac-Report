<?php

namespace App\Modules\Auth\Tests\Feature;

use App\Modules\Auth\Models\User;
use App\Modules\Auth\Notifications\ResetPasswordLink;
use App\Modules\Shared\Enums\UserRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class AdminUserCreationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['queue.default' => 'sync']);
    }

    public function test_admin_can_create_another_admin_and_sends_password_reset_link(): void
    {
        Notification::fake();
        config(['app.frontend_url' => 'https://benahi.test']);
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin, 'api')->postJson('/api/v1/admin/users', [
            'name' => 'Admin Baru',
            'email' => '  Admin.Baru@Benahi.test  ',
            'role' => 'admin',
            'position' => 'Diabaikan Untuk Admin',
            'agency' => 'Diabaikan Untuk Admin',
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.name', 'Admin Baru')
            ->assertJsonPath('data.email', 'admin.baru@benahi.test')
            ->assertJsonPath('data.role', 'admin')
            ->assertJsonPath('data.position', null)
            ->assertJsonPath('data.agency', null)
            ->assertJsonMissingPath('data.password');

        $created = User::where('email', 'admin.baru@benahi.test')->firstOrFail();
        $this->assertSame(UserRole::Admin, $created->role);
        $this->assertNull($created->position);
        $this->assertNull($created->agency);

        Notification::assertSentTo($created, ResetPasswordLink::class, function (ResetPasswordLink $notification) use ($created) {
            return Password::tokenExists($created, $notification->token);
        });
    }

    public function test_admin_can_create_government_account_with_position_and_agency(): void
    {
        Notification::fake();
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin, 'api')->postJson('/api/v1/admin/users', [
            'name' => 'Kepala Dinas',
            'email' => 'kadis@pemda.test',
            'role' => 'government',
            'position' => 'Kepala Dinas',
            'agency' => 'Dinas Pekerjaan Umum',
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.name', 'Kepala Dinas')
            ->assertJsonPath('data.email', 'kadis@pemda.test')
            ->assertJsonPath('data.role', 'government')
            ->assertJsonPath('data.position', 'Kepala Dinas')
            ->assertJsonPath('data.agency', 'Dinas Pekerjaan Umum')
            ->assertJsonMissingPath('data.password');

        $created = User::where('email', 'kadis@pemda.test')->firstOrFail();
        $this->assertSame(UserRole::Government, $created->role);
        $this->assertSame('Kepala Dinas', $created->position);
        $this->assertSame('Dinas Pekerjaan Umum', $created->agency);

        Notification::assertSentTo($created, ResetPasswordLink::class, function (ResetPasswordLink $notification) use ($created) {
            return Password::tokenExists($created, $notification->token);
        });
    }

    public function test_created_account_can_set_password_via_reset_link_and_login(): void
    {
        Notification::fake();
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin, 'api')->postJson('/api/v1/admin/users', [
            'name' => 'Pejabat Baru',
            'email' => 'pejabat@pemda.test',
            'role' => 'government',
            'position' => 'Sekretaris Dinas',
            'agency' => 'Dinas Perhubungan',
        ])->assertCreated();

        $created = User::where('email', 'pejabat@pemda.test')->firstOrFail();
        $token = null;

        Notification::assertSentTo($created, ResetPasswordLink::class, function (ResetPasswordLink $notification) use (&$token) {
            $token = $notification->token;

            return true;
        });

        $this->assertIsString($token);

        $this->postJson('/api/v1/auth/reset-password', [
            'token' => $token,
            'email' => 'pejabat@pemda.test',
            'password' => 'rahasia1234',
            'password_confirmation' => 'rahasia1234',
        ])->assertOk();

        $this->postJson('/api/v1/auth/login', [
            'email' => 'pejabat@pemda.test',
            'password' => 'rahasia1234',
        ])->assertOk()->assertJsonPath('data.user.role', 'government');
    }

    public function test_unauthenticated_request_is_rejected_with_401(): void
    {
        $this->postJson('/api/v1/admin/users', [
            'name' => 'Admin Baru',
            'email' => 'admin2@benahi.test',
            'role' => 'admin',
        ])->assertUnauthorized();
    }

    public function test_non_admin_roles_are_rejected_with_403(): void
    {
        $citizen = User::factory()->create();
        $government = User::factory()->government()->create();

        foreach ([$citizen, $government] as $actor) {
            $this->actingAs($actor, 'api')->postJson('/api/v1/admin/users', [
                'name' => 'Admin Gelap',
                'email' => 'gelap@benahi.test',
                'role' => 'admin',
            ])->assertForbidden();
        }

        $this->assertDatabaseMissing('users', ['email' => 'gelap@benahi.test']);
    }

    public function test_validation_rejects_invalid_payloads_with_422(): void
    {
        $admin = User::factory()->admin()->create(['email' => 'existing@benahi.test']);

        // Missing required fields
        $this->actingAs($admin, 'api')->postJson('/api/v1/admin/users', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'email', 'role']);

        // Disallowed role ("user" or unknown)
        $this->actingAs($admin, 'api')->postJson('/api/v1/admin/users', [
            'name' => 'Warga',
            'email' => 'warga@benahi.test',
            'role' => 'user',
        ])->assertUnprocessable()->assertJsonValidationErrors('role');

        // Duplicate email (case-insensitive)
        $this->actingAs($admin, 'api')->postJson('/api/v1/admin/users', [
            'name' => 'Duplikat',
            'email' => 'EXISTING@BENAHI.TEST',
            'role' => 'admin',
        ])->assertUnprocessable()->assertJsonValidationErrors('email');

        // Government requires position and agency
        $this->actingAs($admin, 'api')->postJson('/api/v1/admin/users', [
            'name' => 'Pejabat Tanpa Jabatan',
            'email' => 'pejabat2@benahi.test',
            'role' => 'government',
        ])->assertUnprocessable()->assertJsonValidationErrors(['position', 'agency']);
    }
}
