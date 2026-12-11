<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequirePermission
{
    public function handle(Request $request, Closure $next, string $permission): Response
    {
        $user = $request->user();
        $ok = $permission === 'super' ? $user?->isSuper() : $user?->hasPerm($permission);
        abort_unless($ok, 403);

        return $next($request);
    }
}
