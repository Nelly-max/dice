<?php

namespace App\Services\Notification;

use App\Models\Customer\CustomerNotification;
use App\Models\Customer\CustomerPushToken;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Sends Hub notifications (customer_notifications) to the customer's phones, so they show in the
 * phone's notification panel, through Expo's push service (https://docs.expo.dev/push-notifications/sending-notifications/).
 *
 * Each notification is sent once (pushed_at). A new one goes out straight after it is created
 * (CustomerNotification::booted); notifications:push (every minute) sends any still waiting,
 * including the ones the hub and business projects write to the same table.
 */
class PhonePush
{
    private const ENDPOINT = 'https://exp.host/--/api/v2/push/send';

    /** send one notification now (best effort; a failure leaves it for the every-minute run) */
    public static function notification(CustomerNotification $n): void
    {
        try {
            if ($n->pushed_at) return;
            $tokens = CustomerPushToken::where('customer_id', $n->customer_id)->pluck('token')->all();
            if ($tokens && !self::send($tokens, $n)) return;
            CustomerNotification::whereKey($n->id)->whereNull('pushed_at')->update(['pushed_at' => now()]);
        } catch (\Throwable $e) {
            Log::warning('Phone notification not sent', ['notification_id' => $n->id, 'message' => $e->getMessage()]);
        }
    }

    /** the ones still waiting (recent only: old notifications are never sent late) */
    public static function pending(int $limit = 200): int
    {
        $sent = 0;
        CustomerNotification::whereNull('pushed_at')
            ->where('created_at', '>=', now()->subMinutes(30))
            ->orderBy('id')
            ->limit($limit)
            ->get()
            ->each(function (CustomerNotification $n) use (&$sent) {
                self::notification($n);
                $sent++;
            });

        // older ones are only marked, so they are never sent days late
        CustomerNotification::whereNull('pushed_at')
            ->where('created_at', '<', now()->subMinutes(30))
            ->limit(1000)
            ->update(['pushed_at' => now()]);

        return $sent;
    }

    /** true when Expo took the messages */
    private static function send(array $tokens, CustomerNotification $n): bool
    {
        $messages = array_map(fn ($to) => [
            'to' => $to,
            'title' => $n->title,
            'body' => $n->body ? mb_substr(strip_tags($n->body), 0, 240) : null,
            'sound' => 'default',
            'channelId' => 'default',
            'priority' => 'high',
            'data' => [
                'notification_id' => (int) $n->id,
                'type' => $n->type,
                'url' => $n->url,
            ],
        ], $tokens);

        $ok = true;
        foreach (array_chunk($messages, 100) as $chunk) {
            $res = Http::timeout(10)->acceptJson()->asJson()->post(self::ENDPOINT, $chunk);
            if (!$res->successful()) {
                Log::warning('Expo push refused a batch', ['status' => $res->status(), 'body' => mb_substr($res->body(), 0, 300)]);
                $ok = false;
                continue;
            }
            // a phone that uninstalled the app / turned notifications off for good: forget it
            foreach ((array) $res->json('data') as $i => $ticket) {
                if (($ticket['status'] ?? '') === 'error' && (($ticket['details']['error'] ?? '') === 'DeviceNotRegistered')) {
                    CustomerPushToken::where('token', $chunk[$i]['to'] ?? '')->delete();
                }
            }
        }

        return $ok;
    }
}
