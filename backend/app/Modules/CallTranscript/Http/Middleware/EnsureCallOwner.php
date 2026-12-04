<?php

namespace App\Modules\CallTranscript\Http\Middleware;

use App\Modules\CallTranscript\Services\CallOwnerGate;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The call transcripts are one person's private phone calls: only the account whose email is
 * OWNER_EMAIL may reach them, whatever its role. Use after `auth:api`.
 */
class EnsureCallOwner
{
    public function __construct(private readonly CallOwnerGate $gate) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user() ?? throw new AuthenticationException;

        abort_unless($this->gate->isOwner($user), 403, 'Hanya pemilik yang bisa membuka transkrip panggilan.');

        return $next($request);
    }
}
