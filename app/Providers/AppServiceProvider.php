<?php

namespace App\Providers;

use App\Listeners\OAuthAuditListener;
use App\Models\User;
use App\Observers\UserObserver;
use App\Services\Audit\AuditContext;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Laravel\Passport\Events\AccessTokenCreated;
use Laravel\Passport\Events\AccessTokenRevoked;
use Laravel\Passport\Events\RefreshTokenCreated;
use Laravel\Passport\Passport;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(AuditContext::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Register custom middleware
        $this->app['router']->aliasMiddleware('permission', \App\Http\Middleware\CheckPermission::class);
        $this->app['router']->aliasMiddleware('sso.eligible', \App\Http\Middleware\CheckSsoEligible::class);
        $this->app['router']->aliasMiddleware('sync.client', \App\Http\Middleware\AuthenticateSyncClient::class);

        // Laravel Passport configuration
        // loadKeysFrom WAJIB dipanggil di Passport 13 untuk inisialisasi $keyPath
        // (tanpa ini akan error "Typed static property must not be accessed before initialization")
        Passport::loadKeysFrom(config('sso.key_path', storage_path()));
        Passport::authorizationView('sso.authorize');
        Passport::tokensExpireIn(now()->addDays(1));
        Passport::refreshTokensExpireIn(now()->addDays(30));
        Passport::personalAccessTokensExpireIn(now()->addMonths(6));

        // Audit log untuk perubahan user (sekaligus bump sync_version)
        User::observe(UserObserver::class);

        // Audit event OAuth2 dari Passport
        $listener = OAuthAuditListener::class;
        Event::listen(AccessTokenCreated::class, [$listener, 'handleAccessTokenCreated']);
        Event::listen(RefreshTokenCreated::class, [$listener, 'handleRefreshTokenCreated']);
        Event::listen(AccessTokenRevoked::class, [$listener, 'handleAccessTokenRevoked']);

        // Rate limit Sync API per client (60 request/menit, dapat diatur via env)
        RateLimiter::for('sync-client', function (Request $request) {
            $clientId = $request->attributes->get('sync_client')?->id;

            return Limit::perMinute((int) config('sso.sync.rate_limit_per_minute', 60))
                ->by($clientId ?: $request->ip());
        });

        // Force HTTPS jika di set di .env (untuk mengatasi warning form submission not secure di production)
        if (env('FORCE_HTTPS', false)) {
            URL::forceScheme('https');
        }
    }
}
