<?php

namespace App\Providers;

use App\Services\SubdivisionBranding;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(SubdivisionBranding::class);
    }

    /**
     * The mobile app's API (routes/api.php, /api/v1): sign-in tokens in the customer database
     * and request limits. Skipped until Laravel Sanctum is installed (composer require
     * laravel/sanctum), so the website keeps working either way.
     */
    private function mobileApi(): void
    {
        \Illuminate\Support\Facades\RateLimiter::for('mobile', function (\Illuminate\Http\Request $request) {
            $who = (class_exists(\Laravel\Sanctum\Sanctum::class) ? $request->user('sanctum')?->getAuthIdentifier() : null)
                ?? $request->header('X-Device-Id')
                ?? $request->ip();

            return \Illuminate\Cache\RateLimiting\Limit::perMinute(max(30, (int) config('mobile.rate_per_minute', 180)))
                ->by('mobile|' . $who);
        });

        // sign-in, sign-up, password codes, closing the account: per network address
        \Illuminate\Support\Facades\RateLimiter::for('mobile-auth', function (\Illuminate\Http\Request $request) {
            return \Illuminate\Cache\RateLimiting\Limit::perMinute(10)->by('mobile-auth|' . $request->ip());
        });

        if (class_exists(\Laravel\Sanctum\Sanctum::class)) {
            \Laravel\Sanctum\Sanctum::usePersonalAccessTokenModel(\App\Models\Customer\PersonalAccessToken::class);
        }
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Every migrations folder runs on its own database and is recorded in that database's
        // own `migrations` table (App\Support\MigrationFolders). Running a folder without its
        // --database would record it in the default database, so it is stopped here.
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Database\Events\MigrationStarted::class, function ($event) {
            $file = (new \ReflectionObject($event->migration))->getFileName();
            $expected = \App\Support\MigrationFolders::connectionForFile($file ?: null);
            $current = \Illuminate\Support\Facades\DB::getDefaultConnection();

            if ($expected && $current !== $expected && !\App\Support\MigrationFolders::sameDatabase($current, $expected)) {
                throw new \RuntimeException(
                    basename((string) $file) . " belongs to the '$expected' database. Run: php artisan migrate:all --only=$expected"
                    . " (or php artisan migrate --database=$expected --path=" . str_replace('\\', '/', dirname(str_replace(base_path() . DIRECTORY_SEPARATOR, '', (string) $file))) . ')'
                );
            }
        });

        // Real client IP behind a proxy/tunnel (used by the M-Pesa callback IP check)
        if ($proxies = trim((string) config('mpesa_security.trusted_proxies', ''))) {
            \Illuminate\Http\Middleware\TrustProxies::at($proxies === '*' ? '*' : array_map('trim', explode(',', $proxies)));
        }

        Relation::morphMap(config('stockables', []));

        $this->mobileApi();

        // Logo and name of the current subdivision, shared with every view.
        View::composer('*', function ($view) {
            $view->with(
                app(SubdivisionBranding::class)->forSegment(request()->segment(1))
            );
        });

        // Cart, checkout and payment pages: branded after the subdivision the
        // customer came from (see RememberShoppingSubdivision), or Smart Market.
        View::composer(['layouts.flow', 'Cart.*', 'Orders.*', 'OrderPayment.*', 'Payment.*'], function ($view) {
            $view->with('shopping', app(SubdivisionBranding::class)->shopping(
                session(\App\Http\Middleware\RememberShoppingSubdivision::KEY)
            ));
        });
    }
}
