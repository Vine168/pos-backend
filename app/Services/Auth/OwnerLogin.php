<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Models\User;
use App\Services\Otp\PhoneNumber;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Owner / manager sign-in with a phone number or email and a password (office and
 * device setup). `pos.login_max_attempts` wrong passwords for one login pause it for
 * `pos.login_lock_minutes`. Unknown logins and wrong passwords get the same answer.
 */
final class OwnerLogin
{
    /** @throws LoginFailed */
    public static function attempt(string $login, string $password): User
    {
        $key = self::key($login);
        $max = (int) config('pos.login_max_attempts');

        if (RateLimiter::tooManyAttempts($key, $max)) {
            throw new LoginFailed(true, 0, RateLimiter::availableIn($key));
        }

        $user = self::find($login);
        // Hash even for unknown logins, so timing does not tell which phones have accounts.
        $ok = Hash::check($password, $user->password ?? '$2y$12$'.str_repeat('a', 53));

        if ($user === null || ! $ok || ! $user->active || ! $user->isTenantUser()) {
            RateLimiter::hit($key, (int) config('pos.login_lock_minutes') * 60);
            $left = max(0, $max - RateLimiter::attempts($key));

            throw $left === 0
                ? new LoginFailed(true, 0, RateLimiter::availableIn($key))
                : new LoginFailed(false, $left);
        }

        RateLimiter::clear($key);

        return $user;
    }

    public static function find(string $login): ?User
    {
        $login = trim($login);

        if (str_contains($login, '@')) {
            return User::query()->whereRaw('lower(email) = ?', [mb_strtolower($login)])->first();
        }

        $phone = PhoneNumber::normalize($login);

        return $phone === null ? null : User::query()->where('phone', $phone)->first();
    }

    private static function key(string $login): string
    {
        $normal = str_contains($login, '@') ? mb_strtolower(trim($login)) : (PhoneNumber::normalize($login) ?? trim($login));

        return 'owner-login:'.hash('sha256', $normal);
    }
}
