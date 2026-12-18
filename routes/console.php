<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;


Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Schedule::command('app:purge-expired-items')->everyMinute();

Schedule::command('app:purge-expired-items')->daily();

Schedule::command('reservation:purge-expired-reservation')->everyMinute();

// rebuild public/sitemap.xml + public/sitemaps/*.xml for Google Search Console (App\Console\Commands\GenerateSitemap)
Schedule::command('sitemap:generate')->dailyAt('02:20');

// Orders paid through the hub (M-Pesa) whose order was not built yet: place them.
Schedule::command('orders:place-paid')->everyMinute()->withoutOverlapping();

// Hub notifications to the customers' phones (the app's push notifications), whichever project wrote them.
Schedule::command('notifications:push')->everyMinute()->withoutOverlapping();
