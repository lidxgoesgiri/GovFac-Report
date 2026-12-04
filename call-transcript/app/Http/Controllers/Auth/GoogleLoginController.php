<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirectResponse;

/**
 * Sign-in with Google, limited to the one owner address in OWNER_EMAIL.
 */
class GoogleLoginController extends Controller
{
    public function show(): Response
    {
        return Inertia::render('auth/login');
    }

    public function redirect(): SymfonyRedirectResponse
    {
        return Socialite::driver('google')->redirect();
    }

    public function callback(Request $request): RedirectResponse
    {
        try {
            $google = Socialite::driver('google')->user();
        } catch (InvalidStateException) {
            return to_route('login')->with('error', 'Sesi login kedaluwarsa. Coba masuk lagi.');
        }

        $owner = (string) config('calls.owner_email');
        $verified = (bool) ($google->user['email_verified'] ?? $google->user['verified_email'] ?? false);

        if ($owner === '' || ! $verified || strcasecmp((string) $google->getEmail(), $owner) !== 0) {
            return to_route('login')->with('error', 'Akun Google ini tidak diizinkan membuka aplikasi.');
        }

        // No password is ever used: the random one only fills the column.
        $user = User::query()->firstOrCreate(
            ['email' => strtolower($owner)],
            ['name' => $google->getName() ?? 'Pemilik', 'password' => Str::random(64)],
        );

        Auth::login($user, remember: true);
        $request->session()->regenerate();

        return redirect()->intended(route('calls.index'));
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return to_route('login');
    }
}
