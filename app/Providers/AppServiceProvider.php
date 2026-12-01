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
