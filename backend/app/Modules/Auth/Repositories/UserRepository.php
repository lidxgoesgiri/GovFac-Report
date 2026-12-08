<?php

namespace App\Modules\Auth\Repositories;

use App\Modules\Auth\Models\User;
use App\Modules\Shared\Enums\UserRole;

class UserRepository
{
    /**
     * @param  array{name: string, email: string, password: string}  $data
     */
    public function createCitizen(array $data): User
    {
        $user = new User([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => $data['password'],
        ]);

        // role tidak fillable; registrasi mandiri selalu menghasilkan warga.
        $user->role = UserRole::User;
        $user->save();

        return $user;
    }

    /**
     * @param  array{name: string, email: string, password: string, position?: ?string, agency?: ?string}  $data
     */
    public function createWithRole(array $data, UserRole $role): User
    {
        $user = new User([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => $data['password'],
            'position' => $data['position'] ?? null,
            'agency' => $data['agency'] ?? null,
        ]);

        // role tidak fillable; ditetapkan secara eksplisit oleh pemanggil di Service.
        $user->role = $role;
        $user->save();

        return $user;
    }
}
