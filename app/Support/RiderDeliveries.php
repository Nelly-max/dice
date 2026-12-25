<?php

namespace App\Support;

use App\Models\Customer\Delivery;
use App\Models\Hub\Rider;

/**
 * A rider's deliveries that are still under way (not delivered / cancelled), used by the
 * delivery map (Hub\RiderLocationController@navigate), the floating "back to the map" button
 * (toast/openDeliveryMap) and the count on the sidebar's Deliveries link.
 */
class RiderDeliveries
{
    /** a delivery that is still the rider's to do, in the order it moves */
    public const ACTIVE = ['rider_assigned', 'rider_arrived_shop', 'waiting_pickup', 'picked_up', 'on_transit', 'delivering', 'in_progress'];

    /** on the way to the customer (the map routes to the drop-off) */
    public const TO_CUSTOMER = ['picked_up', 'on_transit', 'delivering'];

    public const DONE = ['delivered', 'completed', 'canceled', 'cancelled'];

    /** the logged-in customer's rider profile, if any (once per request) */
    public static function rider(): ?Rider
    {
        static $rider = false;
        if ($rider === false) {
            $customer = auth('customer')->user();
            $rider = $customer ? Rider::where('customer_id', $customer->id)->first() : null;
        }

        return $rider;
    }

    /** the delivery the rider is working on now (the newest active one) */
    public static function current(?Rider $rider = null): ?Delivery
    {
        $rider ??= self::rider();
        if (!$rider) {
            return null;
        }

        return rescue(fn () => Delivery::where('rider_account', $rider->rider_account)
            ->whereIn('status', self::ACTIVE)
            ->latest('assigned_at')
            ->latest('id')
            ->first(), null, false);
    }

    /** how many deliveries the rider still has to finish */
    public static function activeCount(?Rider $rider = null): int
    {
        $rider ??= self::rider();
        if (!$rider) {
            return 0;
        }

        return (int) rescue(fn () => Delivery::where('rider_account', $rider->rider_account)
            ->whereIn('status', self::ACTIVE)
            ->count(), 0, false);
    }
}
