<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Illuminate\Http\Middleware\TrustProxies as Middleware;

class TrustProxies extends Middleware
{
    /**
     * The trusted proxies for this application.
     *
     * @var array
     */
    protected $proxies;

    /**
     * TRUSTED_PROXIES in .env: empty when visitors reach this server directly; "*" or a
     * comma list of proxy IPs when it sits behind a load balancer / CDN. Without it, rate
     * limits and logs see the proxy's IP instead of the visitor's.
     */
    public function __construct()
    {
        $value = trim((string) env('TRUSTED_PROXIES', ''));
        if ($value !== '') {
            $this->proxies = $value === '*' ? '*' : array_map('trim', explode(',', $value));
        }
    }

    /**
     * The headers that should be used to detect proxies.
     *
     * @var int
     */
    protected $headers =
    Request::HEADER_X_FORWARDED_FOR |
    Request::HEADER_X_FORWARDED_HOST |
    Request::HEADER_X_FORWARDED_PORT |
    Request::HEADER_X_FORWARDED_PROTO |
    Request::HEADER_X_FORWARDED_AWS_ELB;
}
