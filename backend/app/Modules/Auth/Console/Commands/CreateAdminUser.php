<?php

namespace App\Modules\Auth\Console\Commands;

use App\Modules\Auth\Models\User;
use App\Modules\Auth\Services\AdminUserService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class CreateAdminUser extends Command
{
    protected $signature = 'auth:create-admin
        {--name= : Nama lengkap akun admin}
        {--email= : Alamat email akun admin}
        {--password= : Password awal (kosongkan untuk mengirim tautan reset password)}
        {--send-reset : Kirim tautan reset password setelah akun dibuat}';

    protected $description = 'Membuat akun admin pertama atau tambahan (tanpa Faker, aman di produksi)';

    public function handle(AdminUserService $adminUsers): int
    {
        $name = $this->option('name');
        $email = $this->option('email');
        $password = $this->option('password');
        $sendReset = (bool) $this->option('send-reset');

        if ($this->input->isInteractive()) {
            if (! is_string($name) || trim($name) === '') {
                $name = $this->ask('Nama lengkap admin');
            }

            if (! is_string($email) || trim($email) === '') {
                $email = $this->ask('Email admin');
            }

            if ((! is_string($password) || $password === '') && ! $sendReset) {
                $password = $this->secret('Password awal (kosongkan untuk kirim tautan reset password)');
            }
        }

        $normalized = [
            'name' => is_string($name) ? trim($name) : '',
            'email' => is_string($email) ? mb_strtolower(trim($email)) : '',
            'password' => is_string($password) && $password !== '' ? $password : null,
        ];

        $validator = Validator::make($normalized, [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique(User::class, 'email')],
            'password' => ['nullable', 'string', 'min:8'],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $user = $adminUsers->createAdmin(
            $normalized['name'],
            $normalized['email'],
            $normalized['password'],
            $sendReset,
        );

        $this->info("Akun admin berhasil dibuat: {$user->email} (ID: {$user->id}).");

        if ($normalized['password'] === null || $sendReset) {
            $this->line('Tautan reset password telah dijadwalkan untuk dikirim ke email tersebut.');
        }

        return self::SUCCESS;
    }
}
