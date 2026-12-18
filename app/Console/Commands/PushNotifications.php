<?php

namespace App\Console\Commands;

use App\Services\Notification\PhonePush;
use Illuminate\Console\Command;

/**
 * Sends Hub notifications that have not reached the customers' phones yet (written by this
 * project, the hub or the business app). Runs every minute (routes/console.php).
 */
class PushNotifications extends Command
{
    protected $signature = 'notifications:push';

    protected $description = 'Send new Hub notifications to the customers\' phones';

    public function handle(): int
    {
        $sent = PhonePush::pending();
        if ($sent) $this->line("Sent {$sent} notification(s) to phones.");

        return self::SUCCESS;
    }
}
