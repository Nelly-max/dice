<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

/**
 * Paybill (C2B) addresses are registered by the hub now (one registration per shortcode):
 * on the hub server run  php artisan mpesa:register-urls
 * Registering from here would take the Paybill calls away from the hub.
 */
class MpesaRegisterUrls extends Command
{
    protected $signature = 'mpesa:register-urls';

    protected $description = 'Moved to the hub: run php artisan mpesa:register-urls on the hub';

    public function handle(): int
    {
        $this->warn('The hub receives every M-Pesa call now. Run  php artisan mpesa:register-urls  on the hub server.');

        return self::FAILURE;
    }
}
