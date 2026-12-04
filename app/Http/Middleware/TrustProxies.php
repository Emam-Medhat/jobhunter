<?php

namespace App\Http\Middleware;

use Illuminate\Http\Middleware\TrustProxies as BaseTrustProxies;

/**
 * Trusts the load balancer or reverse proxy named in TRUSTED_PROXIES (read through config so it still works after config:cache).
 * Without it, an app behind HTTPS termination sees plain http: https links, asset URLs, HSTS and secure cookies all go wrong.
 */
class TrustProxies extends BaseTrustProxies
{
    protected function proxies()
    {
        $v = config('app.trusted_proxies');
        if ($v === null || $v === '') { return null; }
        if ($v === '*' || $v === '**') { return $v; }

        return array_values(array_filter(array_map('trim', explode(',', (string) $v))));
    }
}
