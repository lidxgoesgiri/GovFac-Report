<?php

namespace App\Modules\Auth\Http\Controllers;

use App\Modules\Auth\Http\Resources\UserResource;
use App\Modules\Auth\Services\AuthCookieFactory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MeController
{
    public function __invoke(Request $request): JsonResponse
    {
        $response = (new UserResource($request->user()))->response();

        $xsrf = (string) $request->cookie(AuthCookieFactory::XSRF_COOKIE, '');
        if ($xsrf !== '') {
            $response->header(AuthCookieFactory::XSRF_HEADER, $xsrf);
        }

        return $response;
    }
}
