<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Support\Facades\Auth;

/**
 * Mobile app requests carry a bearer token, but most product, cart and coupon routes have no
 * auth:sanctum, so Auth::user() was empty there and every customer was priced as a guest.
 * When the token is valid this makes it the signed-in user for the request, so the price list,
 * Discount Master offers for that customer and the price cache all follow the right person.
 * A missing or bad token changes nothing: the route stays as open or as closed as it was.
 */
class PriceForApiUser
{
    public function handle($request, Closure $next)
    {
        if ($request->bearerToken() && Auth::guard('sanctum')->user()) {
            Auth::shouldUse('sanctum');
        }

        return $next($request);
    }
}
