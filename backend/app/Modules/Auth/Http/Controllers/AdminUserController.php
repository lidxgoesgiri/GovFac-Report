<?php

namespace App\Modules\Auth\Http\Controllers;

use App\Modules\Auth\Http\Requests\CreateAdminUserRequest;
use App\Modules\Auth\Http\Resources\UserResource;
use App\Modules\Auth\Services\AdminUserService;
use Illuminate\Http\JsonResponse;

class AdminUserController
{
    public function __construct(private readonly AdminUserService $adminUsers) {}

    public function __invoke(CreateAdminUserRequest $request): JsonResponse
    {
        $user = $this->adminUsers->create($request->safe()->only([
            'name',
            'email',
            'role',
            'position',
            'agency',
        ]));

        return (new UserResource($user))->response()->setStatusCode(201);
    }
}
