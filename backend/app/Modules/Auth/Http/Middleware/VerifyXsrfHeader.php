<?php

namespace App\Modules\Auth\Http\Middleware;

use App\Modules\Auth\Services\AuthCookieFactory;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Perlindungan CSRF untuk sesi berbasis cookie (double-submit cookie).
 *
 * Browser mengirim cookie secara otomatis, termasuk dari situs lain. Karena itu
 * setiap permintaan yang mengubah data dan membawa cookie sesi wajib menyertakan
 * header X-XSRF-TOKEN yang nilainya sama dengan cookie XSRF-TOKEN. Situs lain
 * tidak bisa membaca cookie itu, jadi tidak bisa mengisi header-nya.
 *
 * Permintaan tanpa cookie sesi (login pertama, klien non-browser) dilewatkan,
 * begitu pula endpoint tamu yang tidak memakai sesi yang sedang ada.
 *
 * Pada deploy lintas domain, frontend tidak bisa membaca cookie milik domain API,
 * jadi nilainya disimpan di memori dan hilang saat halaman dimuat ulang. Karena itu
 * nilai cookie dikirim balik lewat header respons, termasuk pada respons 401, supaya
 * frontend bisa memulihkannya sebelum menukar token yang kedaluwarsa. Hanya origin
 * yang diizinkan CORS yang bisa membaca header itu.
 */
class VerifyXsrfHeader
{
    private const SAFE_METHODS = ['GET', 'HEAD', 'OPTIONS'];

    /**
     * Endpoint tamu: hasilnya tidak bergantung pada sesi yang sedang ada, jadi
     * cookie sesi yang sudah basi tidak boleh menghalangi pengguna masuk lagi.
     */
    private const GUEST_PATHS = [
        'api/v1/auth/login',
        'api/v1/auth/register',
        'api/v1/auth/forgot-password',
        'api/v1/auth/reset-password',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        if ($this->mustVerify($request)) {
            $cookie = (string) $request->cookie(AuthCookieFactory::XSRF_COOKIE);
            $header = (string) $request->header(AuthCookieFactory::XSRF_HEADER);

            abort_if(
                $cookie === '' || ! hash_equals($cookie, $header),
                419,
                'Token CSRF tidak cocok. Muat ulang halaman lalu coba lagi.',
            );
        }

        return $this->shareToken($request, $next($request));
    }

    private function mustVerify(Request $request): bool
    {
        return ! in_array($request->getMethod(), self::SAFE_METHODS, true)
            && $request->cookies->has(AuthCookieFactory::ACCESS_COOKIE)
            && ! $request->is(...self::GUEST_PATHS);
    }

    private function shareToken(Request $request, Response $response): Response
    {
        $token = (string) $request->cookie(AuthCookieFactory::XSRF_COOKIE);

        if ($token === '' || $response->headers->has(AuthCookieFactory::XSRF_HEADER) || $this->replacesToken($response)) {
            return $response;
        }

        $response->headers->set(AuthCookieFactory::XSRF_HEADER, $token);

        return $response;
    }

    /**
     * Respons yang memasang atau menghapus cookie XSRF (login, refresh, logout)
     * sudah menentukan nilainya sendiri; nilai lama tidak boleh ikut dikirim.
     */
    private function replacesToken(Response $response): bool
    {
        foreach ($response->headers->getCookies() as $cookie) {
            if ($cookie->getName() === AuthCookieFactory::XSRF_COOKIE) {
                return true;
            }
        }

        return false;
    }
}
