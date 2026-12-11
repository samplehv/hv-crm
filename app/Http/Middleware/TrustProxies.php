<?php

namespace App\Http\Middleware;

use Illuminate\Http\Middleware\TrustProxies as Base;

/**
 * Trusts only the load balancer named in config('crm.trusted_proxies'), so ip()
 * and isSecure() are real behind AWS (F-4). Read from config, not env(), so it
 * still works after `php artisan config:cache`.
 */
class TrustProxies extends Base
{
    protected function proxies()
    {
        $p = trim((string) config('crm.trusted_proxies'));
        if ($p === '') {
            return null;
        }

        return $p === '*' ? '*' : array_values(array_filter(array_map('trim', explode(',', $p))));
    }
}
