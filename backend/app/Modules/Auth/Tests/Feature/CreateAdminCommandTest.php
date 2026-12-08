<?php

namespace App\Modules\Auth\Tests\Feature;

use App\Modules\Auth\Models\User;
use App\Modules\Auth\Notifications\ResetPasswordLink;
use App\Modules\Shared\Enums\UserRole;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class CreateAdminCommandTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['queue.default' => 'sync']);
    }

    public function test_command_creates_admin_with_explicit_password(): void
    {
        Notification::fake();

        $this->artisan('auth:create-admin', [
            '--name' => 'Admin Pertama',
            '--email' => 'First.Admin@Benahi.test',
            '--password' => 'rahasia1234',
            '--no-interaction' => true,
        ])->assertSuccessful();

        $admin = User::where('email', 'first.admin@benahi.test')->firstOrFail();
        $this->assertSame('Admin Pertama', $admin->name);
        $this->assertSame(UserRole::Admin, $admin->role);
        $this->assertTrue(Hash::check('rahasia1234', $admin->password));
        Notification::assertNothingSent();
    }

    public function test_command_without_password_sends_reset_link(): void
    {
        Notification::fake();

        $this->artisan('auth:create-admin', [
            '--name' => 'Admin Reset',
            '--email' => 'reset.admin@benahi.test',
            '--no-interaction' => true,
        ])->assertSuccessful();

        $admin = User::where('email', 'reset.admin@benahi.test')->firstOrFail();
        $this->assertSame(UserRole::Admin, $admin->role);

        Notification::assertSentTo($admin, ResetPasswordLink::class, function (ResetPasswordLink $notification) use ($admin) {
            return Password::tokenExists($admin, $notification->token);
        });
    }

    public function test_command_rejects_duplicate_or_invalid_input(): void
    {
        User::factory()->admin()->create(['email' => 'taken@benahi.test']);

        $this->artisan('auth:create-admin', [
            '--name' => 'Duplikat',
            '--email' => 'taken@benahi.test',
            '--password' => 'rahasia1234',
            '--no-interaction' => true,
        ])->assertFailed();

        $this->artisan('auth:create-admin', [
            '--name' => 'Pendek',
            '--email' => 'valid@benahi.test',
            '--password' => '123',
            '--no-interaction' => true,
        ])->assertFailed();

        $this->assertDatabaseMissing('users', ['email' => 'valid@benahi.test']);
    }

    public function test_database_seeder_creates_local_accounts_idempotently(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(3, User::count());

        $warga = User::where('email', 'warga@benahi.local')->firstOrFail();
        $admin = User::where('email', 'admin@benahi.local')->firstOrFail();
        $gov = User::where('email', 'pemerintah@benahi.local')->firstOrFail();

        $this->assertSame(UserRole::User, $warga->role);
        $this->assertSame(UserRole::Admin, $admin->role);
        $this->assertSame(UserRole::Government, $gov->role);
        $this->assertNotNull($gov->position);
        $this->assertNotNull($gov->agency);
    }
}
