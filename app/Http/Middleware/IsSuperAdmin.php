<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Support\Facades\Auth;

/**
 * Only the owner account (user_type admin) or staff holding the
 * "Super Admin" role. For actions that can change code, roles or .env,
 * where a per-page permission is not enough.
 */
class IsSuperAdmin
{
    public static function check($user = null): bool
    {
        $user = $user ?: Auth::user();
        if (!$user) {
            return false;
        }
        if ($user->user_type === 'admin') {
            return true;
        }
        return $user->user_type === 'staff' && $user->hasRole('Super Admin');
    }

    public function handle($request, Closure $next)
    {
        if (self::check()) {
            return $next($request);
        }
        abort(403);
    }
}
