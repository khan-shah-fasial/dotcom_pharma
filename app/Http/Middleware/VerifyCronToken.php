<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Guards URLs that a cron job opens (?token=CRON_TOKEN).
 *
 * Without a token set, the URL is refused everywhere except a local machine,
 * so a missing .env value can't leave the job open to the public.
 */
class VerifyCronToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $expected = (string) config('services.cron.secret');

        if ($expected === '') {
            if (app()->environment('local', 'development', 'testing')) {
                return $next($request);
            }

            return response()->json(['status' => 'error', 'message' => 'CRON_TOKEN is not set'], 403);
        }

        if (!hash_equals($expected, (string) $request->query('token', ''))) {
            return response()->json(['status' => 'error', 'message' => 'Invalid token'], 403);
        }

        return $next($request);
    }
}
