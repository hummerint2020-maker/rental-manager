<?php

declare(strict_types=1);

namespace RentalManager\Modules\Identity\Infrastructure;

use RentalManager\Kernel\Http\RateLimit;
use RentalManager\Kernel\Http\RateLimiter;
use RentalManager\Modules\Identity\Application\SignInThrottle;
use RentalManager\Modules\Identity\Domain\LoginIdentifier;
use WP_Error;
use WP_User;

/**
 * Failed sign-in throttle on WordPress's `authenticate` filter (T11.1), so it covers the app's /auth/login and
 * wp-login.php alike. Failures are counted per login (email, mobile or user name, normalized) and per IP. Once
 * either is full the attempt is refused until the window ends, even with the right password, so a lockout says
 * nothing about the password. A success clears the login's count.
 *
 * Wrong sign-in codes (T12.4) fill a count of their own for the login, so someone who locks a login with wrong
 * passwords cannot keep its owner out: the owner can still sign in with a code sent to their email. Codes and
 * passwords share the per-IP count. A login gets at most three codes in 15 minutes and five tries per code, so the
 * code count adds little room to guess. A code sign-in clears both of the login's counts.
 */
final class LoginThrottle implements SignInThrottle
{
    public const LOCKED = 'rm_login_locked';
    /** Five wrong passwords for one login in 15 minutes. */
    public const PER_LOGIN = [5, 900];
    /**
     * A hundred failures from one address in 15 minutes, against any logins. Mobile networks often put many people
     * behind one address, so this stays well above what one person can do and still stops a spray of guesses.
     */
    public const PER_IP = [100, 900];
    /** Three codes sent to one login in 15 minutes. */
    public const CODES_PER_LOGIN = [3, 900];

    public function __construct(private readonly RateLimiter $limiter)
    {
    }

    public static function register(self $throttle): void
    {
        // After every authenticator (core 20, cookies 30, mobile 15), so it sees the final result.
        add_filter('authenticate', [$throttle, 'authenticate'], 99, 3);
    }

    public function authenticate(mixed $user, mixed $login, mixed $password): mixed
    {
        if (!is_string($login) || !is_string($password) || trim($login) === '' || $password === '') {
            return $user;
        }
        $buckets = $this->buckets($login);
        foreach ($buckets as [$bucket, $limit]) {
            $retry = $this->limiter->blocked($bucket, $limit);
            if ($retry !== null) {
                return new WP_Error(
                    self::LOCKED,
                    __('Too many failed sign-in attempts. Please try again later.', 'rental-manager'),
                    ['retry_after' => $retry]
                );
            }
        }
        if ($user instanceof WP_User) {
            $this->limiter->clear($buckets[0][0]);
            return $user;
        }
        foreach ($buckets as [$bucket, $limit]) {
            $this->limiter->record($bucket, $limit);
        }
        return $user;
    }

    public function blocked(string $login): ?int
    {
        foreach ($this->buckets($login, false) as [$bucket, $limit]) {
            $retry = $this->limiter->blocked($bucket, $limit);
            if ($retry !== null) {
                return $retry;
            }
        }
        return null;
    }

    public function failed(string $login): void
    {
        foreach ($this->buckets($login, false) as [$bucket, $limit]) {
            $this->limiter->record($bucket, $limit);
        }
    }

    public function succeeded(string $login): void
    {
        $this->limiter->clear($this->buckets($login, false)[0][0]);
        $this->limiter->clear('login-fail:' . $login);
    }

    public function codeSent(string $login): void
    {
        $this->limiter->hit('login-code:' . $login, new RateLimit(...self::CODES_PER_LOGIN));
    }

    /**
     * @param string $login a password attempt's login as typed, or a code attempt's normalized login (`email:…`,
     *     `mobile:…`) when $password is false
     * @return non-empty-list<array{0: string, 1: RateLimit}> the login's bucket first
     */
    private function buckets(string $login, bool $password = true): array
    {
        $key = $password ? 'login-fail:' . self::normalize($login) : 'login-code-fail:' . $login;
        $buckets = [[$key, new RateLimit(...self::PER_LOGIN)]];
        $peer = $_SERVER['REMOTE_ADDR'] ?? null;
        if (is_string($peer) && filter_var($peer, FILTER_VALIDATE_IP)) {
            $buckets[] = ['login-fail-ip:' . $peer, new RateLimit(...self::PER_IP)];
        }
        return $buckets;
    }

    public static function normalize(string $login): string
    {
        $login = trim($login);
        if (str_contains($login, '@')) {
            return 'email:' . mb_strtolower($login, 'UTF-8');
        }
        $mobile = LoginIdentifier::mobile($login);
        return $mobile !== null ? 'mobile:' . $mobile : 'user:' . mb_strtolower($login, 'UTF-8');
    }
}
