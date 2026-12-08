<?php

namespace App\Modules\Auth\Services;

use App\Modules\Auth\Models\User;
use App\Modules\Auth\Repositories\UserRepository;
use App\Modules\Shared\Enums\UserRole;
use Illuminate\Support\Str;
use InvalidArgumentException;

class AdminUserService
{
    public function __construct(
        private readonly UserRepository $users,
        private readonly PasswordResetService $passwordReset,
    ) {}

    /**
     * Membuat akun admin atau pemerintah oleh admin, lalu mengirim tautan
     * reset password agar pemilik akun menetapkan passwordnya sendiri.
     *
     * @param  array{name: string, email: string, role: string, position?: ?string, agency?: ?string}  $data
     */
    public function create(array $data): User
    {
        $role = UserRole::from($data['role']);

        if (! in_array($role, [UserRole::Admin, UserRole::Government], true)) {
            throw new InvalidArgumentException('Hanya akun admin atau pemerintah yang dapat dibuat melalui endpoint ini.');
        }

        $isGovernment = $role === UserRole::Government;

        $user = $this->users->createWithRole([
            'name' => $data['name'],
            'email' => mb_strtolower(trim($data['email'])),
            'password' => Str::password(32),
            'position' => $isGovernment ? ($data['position'] ?? null) : null,
            'agency' => $isGovernment ? ($data['agency'] ?? null) : null,
        ], $role);

        $this->passwordReset->sendLink($user->email);

        return $user;
    }

    /**
     * Membuat akun admin pertama melalui perintah Artisan.
     * Bila password kosong, dibuat password acak dan dikirim tautan reset password.
     */
    public function createAdmin(string $name, string $email, ?string $password = null, bool $sendReset = false): User
    {
        $needsResetLink = $password === null || $password === '' || $sendReset;

        $user = $this->users->createWithRole([
            'name' => trim($name),
            'email' => mb_strtolower(trim($email)),
            'password' => ($password !== null && $password !== '') ? $password : Str::password(32),
            'position' => null,
            'agency' => null,
        ], UserRole::Admin);

        if ($needsResetLink) {
            $this->passwordReset->sendLink($user->email);
        }

        return $user;
    }
}
