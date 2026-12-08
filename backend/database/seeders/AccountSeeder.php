<?php

namespace Database\Seeders;

use App\Modules\Auth\Models\User;
use App\Modules\Shared\Enums\UserRole;
use Illuminate\Database\Seeder;

/**
 * Seeder akun uji lokal dan staging (Warga, Admin, Pemerintah).
 *
 * Tidak memakai User::factory() / Faker sehingga tetap aman dijalankan
 * pada image produksi maupun staging. Bersifat idempoten berdasarkan email.
 *
 * Kredensial akun uji lokal (password bawaan: `password`, atau ubah lewat
 * env `SEED_DEFAULT_PASSWORD` saat seeding staging/UAT):
 * - Warga      : warga@benahi.local
 * - Admin      : admin@benahi.local
 * - Pemerintah : pemerintah@benahi.local
 */
class AccountSeeder extends Seeder
{
    public function run(): void
    {
        $defaultPassword = (string) env('SEED_DEFAULT_PASSWORD', 'password');

        $accounts = [
            [
                'name' => 'Warga Uji',
                'email' => 'warga@benahi.local',
                'role' => UserRole::User,
                'position' => null,
                'agency' => null,
            ],
            [
                'name' => 'Admin Benahi',
                'email' => 'admin@benahi.local',
                'role' => UserRole::Admin,
                'position' => null,
                'agency' => null,
            ],
            [
                'name' => 'Pejabat Dinas PU',
                'email' => 'pemerintah@benahi.local',
                'role' => UserRole::Government,
                'position' => 'Kepala Bidang Sarana dan Prasarana',
                'agency' => 'Dinas Pekerjaan Umum dan Penataan Ruang',
            ],
        ];

        foreach ($accounts as $account) {
            $user = User::query()->firstOrNew(['email' => $account['email']]);

            if ($user->exists) {
                continue;
            }

            $user->fill([
                'name' => $account['name'],
                'password' => $defaultPassword,
                'position' => $account['position'],
                'agency' => $account['agency'],
            ]);
            $user->role = $account['role'];
            $user->email_verified_at = now();
            $user->save();
        }
    }
}
