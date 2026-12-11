<?php

namespace App\Http\Middleware;

use App\Support\Audit;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Runs after "auth" on every app page:
 * 1. deactivated users are signed out at their next request;
 * 2. admin/director must have passed the email code step this session;
 * 3. idle sessions end after config('crm.idle_timeout_minutes').
 */
class EnsureActiveAndVerified
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user->is_active) {
            return $this->signOut($request, 'Your account is not active. Ask your admin.');
        }

        $last = (int) $request->session()->get('last_seen_at', time());
        if (time() - $last > config('crm.idle_timeout_minutes') * 60) {
            Audit::log('auth.idle_timeout', null, [], $user->id);

            return $this->signOut($request, 'You were signed out after a period of no activity.');
        }
        $request->session()->put('last_seen_at', time());

        if ($user->needsLoginCode() && ! $request->session()->get('second_step_passed')) {
            return redirect()->route('login.code');
        }

        return $next($request);
    }

    private function signOut(Request $request, string $message): Response
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('status', $message);
    }
}
