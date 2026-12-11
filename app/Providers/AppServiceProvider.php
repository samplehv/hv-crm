<?php

namespace App\Providers;

use App\Support\Money;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void
    {
        // Catch mass-assignment mistakes and silently dropped attributes early.
        Model::preventSilentlyDiscardingAttributes(! $this->app->isProduction());
        Model::preventAccessingMissingAttributes(! $this->app->isProduction());

        if ($this->app->isProduction()) {
            URL::forceScheme('https');
        }

        // Separate named limiters so each limit has its own counter.
        RateLimiter::for('login', fn (Request $r) => Limit::perMinute(20)->by('login|'.$r->ip()));
        RateLimiter::for('login-code', fn (Request $r) => Limit::perMinute(10)->by('code|'.($r->user()?->id ?? $r->ip())));
        RateLimiter::for('app', fn (Request $r) => Limit::perMinute(240)->by('app|'.($r->user()?->id ?? $r->ip())));
        RateLimiter::for('uploads', fn (Request $r) => Limit::perMinute(20)->by('up:'.$r->user()?->id));
        RateLimiter::for('export', fn (Request $r) => Limit::perMinute(5)->by('export|'.$r->user()?->id));
        RateLimiter::for('quote-mail', fn (Request $r) => Limit::perHour(20)->by('qmail|'.$r->user()?->id));

        Blade::directive('money', fn ($e) => "<?php echo e(\\App\\Support\\Money::full($e)); ?>");
        Blade::directive('moneyShort', fn ($e) => "<?php echo e(\\App\\Support\\Money::short($e)); ?>");
        Blade::directive('date', fn ($e) => "<?php echo e(optional($e)?->format('d M Y') ?? '—'); ?>");
    }
}
