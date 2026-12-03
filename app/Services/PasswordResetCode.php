<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Cache;

/**
 * Password-reset codes (email or SMS) kept in users.verification_code.
 *
 * Before: the code never expired, was never cleared, and an empty/missing code matched
 * every user whose code was NULL. Now a code is 6 digits, lives 30 minutes, is used once,
 * and 5 wrong tries for an account void it.
 */
class PasswordResetCode
{
    public const TTL_MINUTES = 30;
    public const MAX_ATTEMPTS = 5;

    public static function issue(User $user): string
    {
        $code = (string) random_int(100000, 999999);
        $user->verification_code = $code;
        $user->save();

        Cache::put(self::issuedKey($user), now()->timestamp, now()->addMinutes(self::TTL_MINUTES));
        Cache::forget(self::attemptsKey($user));

        return $code;
    }

    /** True when $code is this user's live reset code. A wrong code counts as an attempt. */
    public static function check(?User $user, $code): bool
    {
        $code = is_scalar($code) ? trim((string) $code) : '';
        if (!$user || !preg_match('/^\d{6}$/', $code)) {
            return false;
        }

        $stored = (string) $user->verification_code;
        if ($stored === '' || !Cache::has(self::issuedKey($user))) {
            return false; // never issued through issue(), or older than TTL
        }

        if (!hash_equals($stored, $code)) {
            $attempts = Cache::increment(self::attemptsKey($user));
            if ($attempts === 1) {
                Cache::put(self::attemptsKey($user), 1, now()->addMinutes(self::TTL_MINUTES));
            }
            if ($attempts >= self::MAX_ATTEMPTS) {
                self::consume($user);
            }
            return false;
        }

        return true;
    }

    /** Void the code after a successful reset (or too many wrong tries). */
    public static function consume(User $user): void
    {
        $user->verification_code = null;
        $user->save();
        Cache::forget(self::issuedKey($user));
        Cache::forget(self::attemptsKey($user));
    }

    private static function issuedKey(User $user): string
    {
        return 'pwreset_issued:' . $user->id;
    }

    private static function attemptsKey(User $user): string
    {
        return 'pwreset_attempts:' . $user->id;
    }
}
