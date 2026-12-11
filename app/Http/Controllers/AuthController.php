<?php

namespace App\Http\Controllers;

use App\Mail\LoginCodeMail;
use App\Models\LoginCode;
use App\Models\TrustedDevice;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

class AuthController extends Controller
{
    private const DEVICE_COOKIE = 'hv_trusted_device';

    public function showLogin()
    {
        return view('auth.login');
    }

    public function login(Request $request)
    {
        $data = $request->validate([
            'email' => ['required', 'email:rfc', 'max:190'],
            'password' => ['required', 'string', 'max:200'],
        ]);
        $email = mb_strtolower(trim($data['email']));
        $ipKey = 'login-ip:'.$request->ip();
        $pairKey = 'login:'.sha1($email.'|'.$request->ip());
        $emailKey = 'login-email:'.sha1($email);

        // Tight limit per (email, IP), a looser one per IP, and a ceiling per email
        // across all IPs (stops spraying one account from many addresses, F-5).
        if (RateLimiter::tooManyAttempts($pairKey, 5) || RateLimiter::tooManyAttempts($ipKey, 30) || RateLimiter::tooManyAttempts($emailKey, 20)) {
            return back()->withErrors(['email' => 'Too many attempts. Try again in 15 minutes.'])->onlyInput('email');
        }

        if (! Auth::attempt(['email' => $email, 'password' => $data['password']])) {
            RateLimiter::hit($pairKey, 900);
            RateLimiter::hit($ipKey, 900);
            RateLimiter::hit($emailKey, 900);
            Audit::log('auth.failed', null, ['email_hash' => hash_hmac('sha256', $email, (string) config('app.key'))]);

            return back()->withErrors(['email' => 'Email or password is incorrect.'])->onlyInput('email');
        }

        $user = Auth::user();
        if (! $user->is_active) {
            Auth::logout();
            RateLimiter::hit($pairKey, 900);
            Audit::log('auth.inactive', null, [], $user->id);

            // Same message as a wrong password, so it doesn't confirm the password (F-5).
            return back()->withErrors(['email' => 'Email or password is incorrect.'])->onlyInput('email');
        }

        RateLimiter::clear($pairKey);
        $request->session()->regenerate();
        $request->session()->put('last_seen_at', time());

        if ($user->needsLoginCode() && ! $this->deviceIsTrusted($request, $user)) {
            $this->sendCode($user);

            return redirect()->route('login.code');
        }

        // Only a super arriving here has passed the second step (trusted device).
        // Others signed in with a password alone, so a later promotion to
        // admin/director still has to go through the email code (F-27).
        return $this->finish($request, $user, $user->needsLoginCode() ? 'trusted_device' : 'password');
    }

    public function showCode(Request $request)
    {
        $user = $request->user();
        if ($stop = $this->codeStepGuard($request)) {
            return $stop;
        }

        return view('auth.code', ['masked' => $this->mask($user->email)]);
    }

    public function verifyCode(Request $request)
    {
        $user = $request->user();
        if ($stop = $this->codeStepGuard($request)) {
            return $stop;
        }
        $data = $request->validate(['code' => ['required', 'digits:6'], 'trust' => ['nullable', 'boolean']]);

        // Lock the code row so parallel posts can't race past the attempt cap
        // or spend one valid code twice (F-28).
        $result = DB::transaction(function () use ($user, $data) {
            $code = LoginCode::where('user_id', $user->id)->whereNull('used_at')
                ->where('expires_at', '>', now())->latest('id')->lockForUpdate()->first();
            if (! $code || $code->attempts >= 5) {
                return 'expired';
            }
            if (! Hash::check($data['code'], $code->code_hash)) {
                $code->increment('attempts');

                return 'wrong';
            }
            $used = LoginCode::whereKey($code->id)->whereNull('used_at')->update(['used_at' => now()]);

            return $used === 1 ? 'ok' : 'expired';
        });

        if ($result === 'expired') {
            return back()->withErrors(['code' => 'This code has expired. Send a new one.']);
        }
        if ($result === 'wrong') {
            Audit::log('auth.code_failed', null, [], $user->id);

            return back()->withErrors(['code' => 'That code is not right. Check the latest email.']);
        }

        $response = $this->finish($request, $user, 'email_code');

        if ($request->boolean('trust')) {
            $token = Str::random(64);
            TrustedDevice::create([
                'user_id' => $user->id,
                'token_hash' => hash('sha256', $token),
                'label' => Str::limit((string) $request->userAgent(), 110),
                'expires_at' => now()->addDays(config('crm.trusted_device_days')),
            ]);
            $response->withCookie(cookie(self::DEVICE_COOKIE, $token, config('crm.trusted_device_days') * 1440, null, null, app()->isProduction() || $request->isSecure(), true, false, 'strict'));
        }

        return $response;
    }

    public function resendCode(Request $request)
    {
        $user = $request->user();
        if ($stop = $this->codeStepGuard($request)) {
            return $stop;
        }
        $key = 'login-code:'.$user->id;
        if (RateLimiter::tooManyAttempts($key, 3)) {
            return back()->withErrors(['code' => 'Please wait a few minutes before asking for another code.']);
        }
        RateLimiter::hit($key, 600);
        $this->sendCode($user);

        return back()->with('status', 'A new code is on its way.');
    }

    public function logout(Request $request)
    {
        Audit::log('auth.sign_out');
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    /** The code step is only for active admin/director accounts that haven't passed it, and not when idle (F-5). */
    private function codeStepGuard(Request $request)
    {
        $user = $request->user();
        $idle = time() - (int) $request->session()->get('last_seen_at', 0) > config('crm.idle_timeout_minutes') * 60;
        if (! $user->is_active || $idle) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->with('status', 'Please sign in again.');
        }
        if (! $user->needsLoginCode() || $request->session()->get('second_step_passed')) {
            return redirect()->route('dashboard');
        }
        $request->session()->put('last_seen_at', time());

        return null;
    }

    private function finish(Request $request, User $user, string $method)
    {
        if ($method !== 'password') {
            $request->session()->put('second_step_passed', true);
        }
        $request->session()->regenerate();
        $user->forceFill(['last_login_at' => now()])->save();
        Audit::log('auth.sign_in', null, ['method' => $method], $user->id);

        return redirect()->intended(route('dashboard'));
    }

    private function sendCode(User $user): void
    {
        LoginCode::where('user_id', $user->id)->whereNull('used_at')->update(['used_at' => now()]);
        $code = (string) random_int(100000, 999999);
        LoginCode::create([
            'user_id' => $user->id,
            'code_hash' => Hash::make($code),
            'expires_at' => now()->addMinutes(config('crm.login_code_minutes')),
        ]);
        Mail::to($user->email)->send(new LoginCodeMail($code, config('crm.login_code_minutes')));
        Audit::log('auth.code_sent', null, [], $user->id);
    }

    private function deviceIsTrusted(Request $request, User $user): bool
    {
        $token = $request->cookie(self::DEVICE_COOKIE);
        if (! is_string($token) || strlen($token) !== 64) {
            return false;
        }

        return TrustedDevice::where('user_id', $user->id)
            ->where('token_hash', hash('sha256', $token))
            ->where('expires_at', '>', now())->exists();
    }

    private function mask(string $email): string
    {
        [$local, $domain] = explode('@', $email, 2) + [1 => ''];

        return mb_substr($local, 0, 1).'••••@'.$domain;
    }
}
