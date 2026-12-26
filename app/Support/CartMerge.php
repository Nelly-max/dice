<?php

namespace App\Support;

use App\Models\Customer\Cart;
use App\Models\Customer\ItemReservation;
use Illuminate\Support\Facades\DB;

/**
 * Signing in: what the visitor put in the cart as a guest moves onto the account.
 *
 * Within a subdivision the cart holds ONE shop. When the guest items and the account's older
 * items come from different shops of the same subdivision, the guest items win (they were
 * just picked) and the account's older items from the other shop are removed. The returned
 * notices say what was replaced, for a message to the customer.
 *
 * Used by the website login (Auth\AuthController) and the app's (Api\V1\AuthController).
 */
class CartMerge
{
    /**
     * @return array<int, string> notices such as "Your Home Market items from Naivas were replaced …"
     */
    public static function adoptGuest(string $sessionId, int $customerId): array
    {
        $guestItems = Cart::where('session_id', $sessionId)->whereNull('user_id')->get();
        if ($guestItems->isEmpty()) {
            return [];
        }

        $notices = [];

        DB::connection((new Cart())->getConnectionName())->transaction(function () use ($guestItems, $customerId, &$notices) {
            // 1. one shop per subdivision: the guest's shop replaces the account's other shop
            $guestShops = $guestItems
                ->filter(fn ($i) => $i->business_account)
                ->groupBy(fn ($i) => self::subdivisionKey((string) $i->stockable_type))
                ->map(fn ($items) => (string) $items->first()->business_account);

            foreach ($guestShops as $key => $guestShop) {
                $types = self::subdivisionTypes($key);
                $older = Cart::where('user_id', $customerId)
                    ->whereIn('stockable_type', $types)
                    ->whereNotNull('business_account')
                    ->where('business_account', '!=', $guestShop)
                    ->get();

                if ($older->isEmpty()) {
                    continue;
                }

                $label = CartRange::label((string) $older->first()->stockable_type);
                $oldName = self::shopName((string) $older->first()->stockable_type, (string) $older->first()->business_account);
                $newName = self::shopName((string) $older->first()->stockable_type, $guestShop);
                $notices[] = 'Your ' . $label . ' items from ' . ($oldName ?: 'another shop')
                    . ' were replaced with the ones you just added' . ($newName ? ' from ' . $newName : '') . '.';

                ItemReservation::whereIn('cart_id', $older->pluck('id'))->delete();
                Cart::whereIn('id', $older->pluck('id'))->delete();
            }

            // 2. move the guest items onto the account (same item: quantities added together)
            foreach ($guestItems as $guestItem) {
                $existing = Cart::where('user_id', $customerId)
                    ->where('stockable_id', $guestItem->stockable_id)
                    ->where('stockable_type', $guestItem->stockable_type)
                    ->where('business_account', $guestItem->business_account)
                    ->first();

                if ($existing) {
                    $existing->increment('quantity', $guestItem->quantity);
                    $guestItem->delete();
                } else {
                    $guestItem->update(['user_id' => $customerId, 'session_id' => null]);
                }
            }
        });

        return $notices;
    }

    /** water sells one row as a refill, a bottle or a truck trip: one subdivision */
    private static function subdivisionKey(string $typeKey): string
    {
        return in_array($typeKey, \App\Models\Water\Inventory::TYPES, true) ? 'water' : $typeKey;
    }

    private static function subdivisionTypes(string $key): array
    {
        return $key === 'water' ? \App\Models\Water\Inventory::TYPES : [$key];
    }

    private static function shopName(string $typeKey, string $account): ?string
    {
        try {
            $checker = CartRange::checker($typeKey);

            return $checker && method_exists($checker, 'shopName') ? $checker->shopName($account) : null;
        } catch (\Throwable) {
            return null;
        }
    }
}
