<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * A rider's payout number (finance.rider_payment_profiles): the M-Pesa number their
 * earnings are sent to by B2C ("Send Money"). Payouts are paid ONLY to this profile
 * (business app ApprovedDisbursementService), so the number the rider typed on their
 * rider account (riders.mpesa_number) is copied here:
 *   - when the hub approves the rider (hub TeamController::approveRiderApplication)
 *   - when an active rider changes their M-Pesa number (website / app rider details)
 */
class RiderPayout
{
    /** 0712 345 678 / +254712345678 / 712345678 -> 254712345678 */
    public static function normalize(?string $number): string
    {
        $d = preg_replace('/\D+/', '', (string) $number);
        if (str_starts_with($d, '0')) {
            $d = '254' . substr($d, 1);
        } elseif (strlen($d) === 9) {
            $d = '254' . $d;
        }

        return $d;
    }

    /** 254712345678 -> 0712 345 678 */
    public static function display(?string $number): string
    {
        $d = self::normalize($number);
        if (str_starts_with($d, '254') && strlen($d) === 12) {
            $d = '0' . substr($d, 3);
        }

        return strlen($d) === 10 ? substr($d, 0, 4) . ' ' . substr($d, 4, 3) . ' ' . substr($d, 7) : $d;
    }

    /**
     * Make the rider's active payout profile pay $mpesa.
     *
     * @return array{changed: bool, created: bool, old: ?string}
     *   changed: the profile now pays a different number than before
     *   created: the rider had no profile yet
     *   old:     the number it paid before (null when new)
     */
    public static function sync(string $riderAccount, ?string $mpesa, ?string $name = null): array
    {
        $number = self::normalize($mpesa);
        if ($riderAccount === '' || strlen($number) < 12) {
            return ['changed' => false, 'created' => false, 'old' => null];
        }

        return DB::connection('finance')->transaction(function () use ($riderAccount, $number, $name) {
            $db = DB::connection('finance');

            $method = $db->table('payment_methods')
                ->where('status', 'active')
                ->get()
                ->first(fn ($m) => in_array(strtolower(trim((string) $m->name)), ['send money', 'send_money', 'b2c'], true));

            if (!$method) {
                throw new \RuntimeException('No active "Send Money" payment method is set up in finance.');
            }

            $profile = $db->table('rider_payment_profiles')
                ->where('rider_account', $riderAccount)
                ->lockForUpdate()
                ->first();

            $values = [
                'payment_method_id' => $method->id,
                'payment_number' => $number,
                'status' => 'active',
                'updated_at' => now(),
            ] + (filled($name) ? ['account_name' => $name] : []);

            if (!$profile) {
                $db->table('rider_payment_profiles')->insert($values + [
                    'rider_account' => $riderAccount,
                    'account_number' => null,
                    'created_at' => now(),
                ]);

                return ['changed' => true, 'created' => true, 'old' => null];
            }

            $old = (string) ($profile->payment_number ?? '');
            $same = self::normalize($old) === $number && $profile->status === 'active';

            if (!$same) {
                $db->table('rider_payment_profiles')->where('id', $profile->id)->update($values);
            }

            return ['changed' => !$same && self::normalize($old) !== $number, 'created' => false, 'old' => $old !== '' ? $old : null];
        });
    }

    /**
     * Website / app: an ACTIVE rider saved their details. Their payout number follows the
     * M-Pesa number they typed straight away, and they get an SMS when it changed (on the
     * phone on their account and on the old payout number), so a change they did not make
     * is noticed. Riders still being reviewed are synced when the hub approves them.
     */
    public static function afterRiderSaved(object $rider): void
    {
        if (strtolower((string) ($rider->account_status ?? '')) !== 'active' || blank($rider->rider_account ?? null)) {
            return;
        }

        try {
            $r = self::sync((string) $rider->rider_account, (string) ($rider->mpesa_number ?? ''), $rider->name ?? null);
        } catch (\Throwable $e) {
            report($e);

            return;
        }

        if (!$r['changed'] || $r['created']) {
            return;
        }

        $text = 'Smart Market: your rider payout number was changed to M-Pesa ' . self::display($rider->mpesa_number)
            . '. Your earnings will now be sent there. If you did not make this change, call 0182553580 now.';

        $to = collect([$rider->phone ?? null, $r['old']])
            ->filter()
            ->map(fn ($n) => self::normalize($n))
            ->filter(fn ($n) => strlen($n) === 12)
            ->unique();

        foreach ($to as $phone) {
            try {
                app(\App\Services\Notification\SMS\TalkSasaService::class)->send($phone, $text);
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }
}
