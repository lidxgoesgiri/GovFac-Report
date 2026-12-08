<?php

namespace App\Modules\Auth\Services;

use App\Modules\Auth\Events\UserLoggedIn;
use App\Modules\Auth\Models\User;
use App\Modules\Auth\Repositories\UserRepository;
use Carbon\CarbonImmutable;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Cache\CacheManager;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use PHPOpenSourceSaver\JWTAuth\Exceptions\JWTException;
use PHPOpenSourceSaver\JWTAuth\JWTGuard;
use PHPOpenSourceSaver\JWTAuth\Payload;
use PHPOpenSourceSaver\JWTAuth\Token;

class AuthService
{
    private const REFRESH_ROTATION_KEY = 'auth:refresh-rotation:';

    private const REFRESH_LOCK_KEY = 'auth:refresh-lock:';

    private const REFRESH_LOCK_SECONDS = 5;

    public function __construct(
        private readonly UserRepository $users,
        private readonly AuthFactory $auth,
        private readonly TokenFreshness $freshness,
        private readonly CacheManager $cache,
    ) {}

    /**
     * @param  array{name: string, email: string, password: string}  $data
     */
    public function register(array $data): User
    {
        return $this->users->createCitizen($data);
    }

    /**
     * @return array{user: User, token: string}
     *
     * @throws AuthenticationException
     */
    public function login(string $email, string $password, ?string $ip, ?string $userAgent): array
    {
        $normalizedEmail = mb_strtolower(trim($email));
        $token = $this->guard()->attempt(['email' => $normalizedEmail, 'password' => $password]);

        if (! is_string($token)) {
            // Pesan sengaja sama untuk email tidak dikenal maupun password salah.
            throw new AuthenticationException('Email atau password salah.');
        }

        /** @var User $user */
        $user = $this->guard()->user();

        UserLoggedIn::dispatch($user->id, $ip, $userAgent, CarbonImmutable::now());

        return ['user' => $user, 'token' => $token];
    }

    /**
     * Tukar token (boleh sudah kedaluwarsa, asal masih dalam masa refresh)
     * dengan token baru. Token lama masuk blacklist secara langsung, tetapi
     * permintaan paralel dari tab lain dalam masa tenggang singkat (grace window)
     * menerima token hasil rotasi yang sama. Pemakaian ulang token lama setelah
     * masa tenggang dianggap serangan reuse dan mencabut seluruh sesi pengguna.
     *
     * @return array{user: User, token: string}
     *
     * @throws AuthenticationException
     */
    public function refresh(): array
    {
        $guard = $this->guard();
        $token = $this->currentToken($guard);

        if ($token === null) {
            throw new AuthenticationException('Sesi berakhir. Silakan login kembali.');
        }

        $payload = $this->decodeForRefresh($guard, $token);
        $jti = (string) $payload->get('jti');

        if ($jti === '') {
            throw new AuthenticationException('Sesi berakhir. Silakan login kembali.');
        }

        $store = $this->cache->store();

        /** @var array{user: User, token: string} */
        return $store->lock(self::REFRESH_LOCK_KEY.$jti, self::REFRESH_LOCK_SECONDS)
            ->block(self::REFRESH_LOCK_SECONDS, function () use ($guard, $payload, $jti, $store): array {
                $rotationKey = self::REFRESH_ROTATION_KEY.$jti;
                $rotation = $store->get($rotationKey);

                if (is_array($rotation) && isset($rotation['token'], $rotation['grace_until'])) {
                    return $this->handleRotatedTokenReuse(
                        $guard,
                        $payload,
                        (string) $rotation['token'],
                        (int) $rotation['grace_until'],
                    );
                }

                try {
                    $newToken = $guard->refresh();
                    /** @var User|null $user */
                    $user = $guard->setToken($newToken)->user();
                    $issuedAt = (int) $guard->payload()->get('iat');
                } catch (JWTException) {
                    throw new AuthenticationException('Sesi berakhir. Silakan login kembali.');
                }

                // iat dipertahankan saat refresh, jadi token yang terbit sebelum
                // password diganti atau sesi dicabut tetap terdeteksi di sini.
                if ($user === null || $this->freshness->isStale($user, $issuedAt)) {
                    $this->logout();

                    throw new AuthenticationException('Sesi berakhir. Silakan login kembali.');
                }

                $now = CarbonImmutable::now();
                $graceSeconds = max(0, (int) config('jwt.refresh_grace_period', 15));
                $refreshWindowSeconds = ((int) config('jwt.refresh_ttl', 10080)) * 60;
                $remainingSeconds = max($graceSeconds, ($issuedAt + $refreshWindowSeconds) - $now->getTimestamp() + 60);

                $store->put(
                    $rotationKey,
                    [
                        'token' => $newToken,
                        'grace_until' => $now->addSeconds($graceSeconds)->getTimestamp(),
                    ],
                    $remainingSeconds,
                );

                return ['user' => $user, 'token' => $newToken];
            });
    }

    /**
     * Tidak pernah gagal: token yang hilang, sudah kedaluwarsa, atau tidak sah
     * tetap dianggap logout. Token yang sudah kedaluwarsa tetapi masih berada
     * dalam masa refresh tetap di-blacklist agar tidak bisa dipakai untuk refresh.
     */
    public function logout(): void
    {
        $guard = $this->guard();

        try {
            $token = $this->currentToken($guard);

            if ($token === null) {
                return;
            }

            $manager = $guard->manager();
            $manager->setRefreshFlow(true);

            try {
                // forceForever = true memastikan token langsung masuk blacklist
                // tanpa menunggu grace period, baik saat masih aktif maupun expired.
                $manager->invalidate($token, true);
            } finally {
                $manager->setRefreshFlow(false);
            }
        } catch (JWTException) {
            // Tidak ada token sah yang perlu di-blacklist.
        } finally {
            $guard->unsetToken();
            $guard->forgetUser();
        }
    }

    /**
     * @return array{user: User, token: string}
     *
     * @throws AuthenticationException
     */
    private function handleRotatedTokenReuse(
        JWTGuard $guard,
        Payload $payload,
        string $rotatedToken,
        int $graceUntil,
    ): array {
        $now = CarbonImmutable::now();

        if ($now->getTimestamp() <= $graceUntil) {
            try {
                /** @var User|null $user */
                $user = $guard->setToken($rotatedToken)->user();
                $issuedAt = (int) $guard->payload()->get('iat');
            } catch (JWTException) {
                throw new AuthenticationException('Sesi berakhir. Silakan login kembali.');
            }

            if ($user === null || $this->freshness->isStale($user, $issuedAt)) {
                throw new AuthenticationException('Sesi berakhir. Silakan login kembali.');
            }

            return ['user' => $user, 'token' => $rotatedToken];
        }

        // Reuse token lama setelah grace window: cabut seluruh sesi pengguna.
        $subjectId = $payload->get('sub');

        if (is_numeric($subjectId)) {
            $user = $this->users->findById((int) $subjectId);

            if ($user !== null) {
                $this->users->revokeAllSessions($user, $now);
            }
        }

        throw new AuthenticationException('Sesi berakhir. Silakan login kembali.');
    }

    /**
     * @throws AuthenticationException
     */
    private function decodeForRefresh(JWTGuard $guard, Token $token): Payload
    {
        $manager = $guard->manager();
        $manager->setRefreshFlow(true);

        try {
            return $manager->decode($token, false);
        } catch (JWTException) {
            throw new AuthenticationException('Sesi berakhir. Silakan login kembali.');
        } finally {
            $manager->setRefreshFlow(false);
        }
    }

    private function currentToken(JWTGuard $guard): ?Token
    {
        return $guard->setRequest($guard->getRequest())->getToken();
    }

    private function guard(): JWTGuard
    {
        /** @var JWTGuard $guard */
        $guard = $this->auth->guard('api');

        return $guard;
    }
}
