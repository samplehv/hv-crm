<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Behind the AWS load balancer: trusted proxies come from config('crm.trusted_proxies') (F-4).
        $middleware->replace(\Illuminate\Http\Middleware\TrustProxies::class, \App\Http\Middleware\TrustProxies::class);
        $middleware->web(append: [\App\Http\Middleware\SecurityHeaders::class]);
        // Only answer for the CRM's own host, so links built from the request can't
        // point at another domain (C-1). Skipped locally and in tests by the framework.
        $middleware->trustHosts(subdomains: false);
        // A password change signs out the user's other sessions whatever the session store (C-6).
        $middleware->authenticateSessions();
        $middleware->alias([
            'crm' => \App\Http\Middleware\EnsureActiveAndVerified::class,
            'perm' => \App\Http\Middleware\RequirePermission::class,
        ]);
        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->redirectUsersTo(fn () => route('dashboard'));
        $middleware->encryptCookies();
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
