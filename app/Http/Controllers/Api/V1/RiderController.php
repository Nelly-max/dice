<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Web\Hub\RiderController as WebRider;
use App\Http\Controllers\Web\Hub\RiderLocationController as WebLocation;
use App\Models\Customer\Delivery;
use App\Models\Customer\OrderBusiness;
use App\Models\Customer\OrderCustomerDetail;
use App\Models\Hub\Marketer;
use App\Models\Hub\Professional;
use App\Models\Hub\Rider;
use App\Models\Hub\RiderLocation;
use App\Support\RiderDeliveries;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;

/**
 * The Hub and the rider's work on the app. Every rider action runs the website's own
 * Hub\RiderController / Hub\RiderLocationController (same checks: 100 m from the shop to
 * arrive, 300 m from the customer to deliver, only active riders go online), through relay().
 * MobileSession signs the token's customer in on the website's 'customer' guard for the request.
 *
 *   GET  /hub                                    dashboard: counts, roles, sidebar badges, rider
 *   POST /rider/status                           online | offline
 *   POST /rider/location                         the phone's GPS (every few seconds while online)
 *   GET  /rider/request                          the delivery request waiting for this rider, if any
 *   POST /rider/requests/{id}/accept             accept it
 *   GET  /rider/deliveries                       my deliveries
 *   GET  /rider/deliveries/{id}                  one delivery: route, people, fee, note, timeline
 *   GET  /rider/deliveries/{id}/state            where it is up to (the map checks every few seconds)
 *   POST /rider/deliveries/{id}/arrived-shop     at the shop (within 100 m)
 *   POST /rider/deliveries/{id}/pickup           got the order (after the shop hands it over)
 *   POST /rider/deliveries/{id}/start            on the way to the customer
 *   POST /rider/deliveries/{id}/deliver          delivered (within 300 m)
 *   POST /rider/gps                               the phone's location was switched off / on again
 *                                                (state=off|on); see "Location off" below
 *   GET  /rider/route?from=lat,lng&to=lat,lng     the road route for a motorbike (Google Routes
 *                                                TWO_WHEELER, DRIVE where two-wheeler has no route)
 */
class RiderController extends ApiController
{
    /* ------------------------------------------------------------------ the Hub */

    public function hub()
    {
        $customer = $this->customer();
        $rider = $this->rider();
        $marketer = rescue(fn () => Marketer::where('customer_id', $customer->id)->first(), null, false);
        $pro = rescue(fn () => Professional::where('customer_id', $customer->id)->first(), null, false);

        $count = fn (string $table, string $column = 'customer_id') => (int) rescue(
            fn () => DB::connection('customer')->table($table)->where($column, $customer->id)->count(), 0, false
        );

        $newJobs = $pro ? (int) rescue(fn () => DB::connection('customer')->table('professional_jobs')
            ->where('professional_id', $pro->id)->where('status', 'new')->count(), 0, false) : 0;

        return $this->ok([
            'tiles' => [
                'purchases' => 0,   // the website shows 0 here too (Purchases is "Soon")
                'bookings' => $count('bookings'),
                'services' => $pro ? $count('professional_jobs', 'professional_id') : 0,
            ],
            'orders' => $count('orders'),
            'roles' => [
                'rider' => $rider ? ['status' => (string) ($rider->account_status ?: 'pending')] : null,
                'marketer' => $marketer ? ['status' => 'active'] : null,
                'professional' => $pro ? ['status' => (string) $pro->account_status] : null,
            ],
            'badges' => [
                'deliveries' => $rider ? RiderDeliveries::activeCount($rider) : 0,
                'jobs' => $newJobs,
                'notifications' => (int) rescue(fn () => \App\Models\Customer\CustomerNotification::where('customer_id', $customer->id)->unread()->count(), 0, false),
            ],
            'rider' => $rider ? $this->riderState($rider) : null,
        ]);
    }

    /* ------------------------------------------------------------------ online / location */

    public function status(Request $request)
    {
        $request->validate([
            'status' => ['required', 'in:online,offline'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'reason' => ['nullable', 'in:rider,location_off'],
        ]);
        $rider = $this->rider();
        if (!$rider) {
            return $this->fail('You don’t have a rider account.', 404, 'not_a_rider');
        }

        // like Uber and Bolt: no going online without a location (the request goes to the riders
        // nearest the shop, so a rider the system can't place can't be offered anything)
        if ($request->input('status') === 'online' && !$request->filled(['latitude', 'longitude'])) {
            $seen = rescue(fn () => RiderLocation::where('rider_id', $rider->id)->value('last_seen'), null, false);
            if (!$seen || \Illuminate\Support\Carbon::parse($seen)->lt(now()->subMinutes(2))) {
                return $this->fail('Turn on your phone’s location to go online: shops and customers need to see where you are.', 422, 'location_required');
            }
        }
        if ($request->input('status') === 'online') {
            Cache::forget(self::GPS_OFF . $rider->id);
        }
        if ($request->input('reason') === 'location_off') {
            Log::info('Rider went offline: location switched off', ['rider_id' => $rider->id]);
        }

        // going online with the phone's position: keep it first (the website's page sends its
        // GPS before the switch), so a first-time rider's location row has coordinates
        if ($request->filled(['latitude', 'longitude'])) {
            rescue(fn () => RiderLocation::updateOrCreate(
                ['rider_id' => $rider->id],
                ['latitude' => (float) $request->latitude, 'longitude' => (float) $request->longitude, 'last_seen' => now()]
            ), null, true);
        }

        try {
            $response = $this->relay(app()->call([app(WebLocation::class), 'updateStatus']));
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            report($e);

            return $this->fail('Could not change your status right now. Please try again.', 500, 'status_failed');
        }
        if ($response->getStatusCode() >= 400) {
            return $response;
        }

        return $this->ok($this->riderState($this->rider()));
    }

    public function location()
    {
        return $this->relay(app()->call([app(WebLocation::class), 'updateRiderLocation']));
    }

    /* ------------------------------------------------------------------ requests */

    public function pending()
    {
        if (!$this->rider()) {
            return $this->fail('You don’t have a rider account.', 404, 'not_a_rider');
        }
        $body = app()->call([app(WebRider::class), 'pendingRequest'])->getData(true);
        $request = !empty($body['success']) ? ($body['request'] ?? null) : null;

        // what the rider would earn, on the request card (fee, 10% service fee, what they get)
        if ($request && !empty($request['delivery_id'])) {
            $delivery = Delivery::find($request['delivery_id']);
            if ($delivery) $request += $this->earnings($delivery);
        }

        // "nothing waiting" is not an error for the app
        return $this->ok(['request' => $request]);
    }

    public function accept(int $id)
    {
        try {
            $response = $this->relay(app()->call([app(WebRider::class), 'acceptDelivery'], ['id' => $id]));
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return $this->fail('This request has expired or was taken by another rider.', 410, 'request_gone');
        }
        if ($response->getStatusCode() >= 400) {
            return $response;
        }

        return $this->ok($this->riderState($this->rider()));
    }

    /* ------------------------------------------------------------------ deliveries */

    public function deliveries()
    {
        $rider = $this->rider();
        if (!$rider) {
            return $this->ok([]);
        }

        $rows = Delivery::where('rider_account', $rider->rider_account)->latest('created_at')->limit(200)->get();

        return $this->ok($rows->map(fn (Delivery $d) => $this->summary($d))->values());
    }

    public function show(int $id)
    {
        $delivery = $this->mine($id);
        if (!$delivery) {
            return $this->fail('This delivery isn’t one of yours.', 404, 'not_found');
        }

        $order = null;
        $place = null;
        try {
            $order = optional($delivery->order)->order;
            if ($order) {
                $details = OrderCustomerDetail::where('order_id', $order->id)->first(['delivery_note', 'delivery_location']);
                $place = $details->delivery_location ?? null;
                $note = $order->delivery_note ?: ($details->delivery_note ?? null);
            }
        } catch (\Throwable $e) {
            report($e);
        }

        $active = in_array($delivery->status, RiderDeliveries::ACTIVE, true);
        $at = fn ($t) => $t ? $t->toIso8601String() : null;

        return $this->ok($this->summary($delivery) + [
            'pickup' => [
                'name' => $delivery->pickup_name ?: 'The shop',
                'phone' => $delivery->pickup_phone,
                'lat' => $this->num($delivery->pickup_latitude),
                'lng' => $this->num($delivery->pickup_longitude),
            ],
            'dropoff' => [
                'name' => $delivery->customer_name ?: 'The customer',
                // the customer's phone only while the delivery is under way (as on the website)
                'phone' => $active ? $delivery->customer_phone : null,
                'place' => $place,
                'lat' => $this->num($delivery->dropoff_latitude),
                'lng' => $this->num($delivery->dropoff_longitude),
            ],
            'eta_minutes' => $delivery->eta_minutes ? (int) $delivery->eta_minutes : null,
            'order_number' => $order->order_id ?? null,
            'note' => trim((string) ($note ?? '')) ?: null,
            'timeline' => [
                ['key' => 'assigned', 'label' => 'Assigned to you', 'at' => $at($delivery->assigned_at)],
                ['key' => 'at_shop', 'label' => 'Arrived at the shop', 'at' => $at($delivery->arrived_shop_at)],
                ['key' => 'picked_up', 'label' => 'Picked up', 'at' => $at($delivery->picked_up_at)],
                ['key' => 'delivered', 'label' => 'Delivered', 'at' => $at($delivery->delivered_at)],
                ['key' => 'completed', 'label' => 'Completed', 'at' => $at($delivery->completed_at)],
                ...($delivery->cancelled_at ? [['key' => 'cancelled', 'label' => 'Cancelled', 'at' => $at($delivery->cancelled_at)]] : []),
            ],
            'me' => $this->lastPosition(),
        ]);
    }

    public function state(int $id)
    {
        return $this->step($id, 'deliveryState');
    }

    public function arrived(int $id)
    {
        return $this->step($id, 'arrivedAtShop');
    }

    public function pickup(int $id)
    {
        return $this->step($id, 'pickupDelivery');
    }

    public function start(int $id)
    {
        return $this->step($id, 'startDelivery');
    }

    public function deliver(int $id)
    {
        return $this->step($id, 'completeDelivery');
    }

    /* ------------------------------------------------------------------ location off */

    /**
     * The phone's location was switched off (state=off) or back on (state=on). How the app
     * handles it, as Uber and Bolt do:
     *   - online, no delivery: a red bar with a 60-second countdown; still off after that, the app
     *     takes the rider offline (status=offline, reason=location_off).
     *   - on a delivery: the delivery is never stopped. The app keeps warning until location is
     *     back, and takes the rider offline once that delivery is done if it is still off.
     * Here it is noted for the shop and the customer (Cache "rider.gps_off.{id}": since when), so
     * their screens can say "the rider's location is updating" instead of a frozen pin, and the
     * business app's rider search already skips riders whose last position is over 5 minutes old.
     */
    public const GPS_OFF = 'rider.gps_off.';

    public function gps(Request $request)
    {
        $request->validate(['state' => ['required', 'in:off,on']]);
        $rider = $this->rider();
        if (!$rider) {
            return $this->fail('You don’t have a rider account.', 404, 'not_a_rider');
        }
        if ($request->input('state') === 'off') {
            Cache::add(self::GPS_OFF . $rider->id, now()->toIso8601String(), now()->addHours(8));
        } else {
            Cache::forget(self::GPS_OFF . $rider->id);
        }

        return $this->ok($this->riderState($rider));
    }

    /* ------------------------------------------------------------------ route */

    /**
     * The road route the map draws (the website's delivery-nav.js asks Google Directions in the
     * browser; the app asks through the server, with the server key). Motorbike first
     * (TWO_WHEELER), then car roads (DRIVE) where Google has no two-wheeler route. Google's
     * alternatives are asked for too, and the SHORTEST one (fewest metres) is used.
     * The website's delivery map uses this as well (route rider.route.web).
     * Answers the encoded polyline, metres and seconds. Cached 2 minutes per ~50 m.
     */
    public function route(\Illuminate\Http\Request $request)
    {
        $data = $request->validate([
            'from' => ['required', 'regex:/^-?\d{1,2}(\.\d+)?,-?\d{1,3}(\.\d+)?$/'],
            'to' => ['required', 'regex:/^-?\d{1,2}(\.\d+)?,-?\d{1,3}(\.\d+)?$/'],
        ]);
        [$fLat, $fLng] = array_map('floatval', explode(',', $data['from']));
        [$tLat, $tLng] = array_map('floatval', explode(',', $data['to']));
        $key = config('services.google_maps.server_key') ?: config('services.google_maps.api_key');
        if (!$key) {
            return $this->fail('Routes aren’t set up on the server yet.', 503, 'no_routes');
        }

        $round = fn ($v) => round($v, 3); // ~100 m: nearby fixes share a cached route
        $cacheKey = 'rider.route.short.' . md5(implode(',', [$round($fLat), $round($fLng), $round($tLat), $round($tLng)]));

        $route = \Illuminate\Support\Facades\Cache::remember($cacheKey, 120, function () use ($fLat, $fLng, $tLat, $tLng, $key) {
            foreach (['TWO_WHEELER', 'DRIVE'] as $mode) {
                try {
                    $res = \Illuminate\Support\Facades\Http::timeout(12)
                        ->withHeaders([
                            'X-Goog-Api-Key' => $key,
                            'X-Goog-FieldMask' => 'routes.distanceMeters,routes.duration,routes.polyline.encodedPolyline',
                        ])
                        ->post('https://routes.googleapis.com/directions/v2:computeRoutes', [
                            'origin' => ['location' => ['latLng' => ['latitude' => $fLat, 'longitude' => $fLng]]],
                            'destination' => ['location' => ['latLng' => ['latitude' => $tLat, 'longitude' => $tLng]]],
                            'travelMode' => $mode,
                            'routingPreference' => $mode === 'DRIVE' ? 'TRAFFIC_AWARE' : 'TRAFFIC_UNAWARE',
                            'polylineQuality' => 'HIGH_QUALITY',
                            'computeAlternativeRoutes' => true,
                            'languageCode' => 'en-US',
                            'units' => 'METRIC',
                        ]);
                    // the shortest of Google's routes (its first is the fastest, often longer)
                    $r = $res->successful()
                        ? collect($res->json('routes') ?? [])
                            ->filter(fn ($x) => !empty($x['polyline']['encodedPolyline']))
                            ->sortBy(fn ($x) => (int) ($x['distanceMeters'] ?? PHP_INT_MAX))
                            ->first()
                        : null;
                    if ($r && !empty($r['polyline']['encodedPolyline'])) {
                        return [
                            'mode' => $mode === 'TWO_WHEELER' ? 'motorbike' : 'car',
                            'polyline' => $r['polyline']['encodedPolyline'],
                            'meters' => (int) ($r['distanceMeters'] ?? 0),
                            'seconds' => (int) rtrim((string) ($r['duration'] ?? '0s'), 's'),
                        ];
                    }
                    if (!$res->successful()) {
                        \Illuminate\Support\Facades\Log::warning('Rider route: Google Routes error', ['mode' => $mode, 'status' => $res->status(), 'body' => mb_substr($res->body(), 0, 500)]);
                    }
                } catch (\Throwable $e) {
                    report($e);
                }
            }

            return null;
        });

        return $route ? $this->ok($route) : $this->fail('No road route found right now.', 404, 'no_route');
    }

    /* ------------------------------------------------------------------ helpers */

    /** run one of the website's delivery actions on one of this rider's deliveries */
    private function step(int $id, string $method)
    {
        $delivery = $this->mine($id);
        if (!$delivery) {
            return $this->fail('This delivery isn’t one of yours.', 404, 'not_found');
        }

        return $this->relay(app()->call([app(WebRider::class), $method], ['delivery' => $delivery]));
    }

    private function rider(): ?Rider
    {
        $customer = $this->customer();

        return $customer ? rescue(fn () => Rider::where('customer_id', $customer->id)->first(), null, false) : null;
    }

    private function mine(int $id): ?Delivery
    {
        $rider = $this->rider();

        return $rider ? Delivery::where('rider_account', $rider->rider_account)->find($id) : null;
    }

    /** the rider's account state, online switch and the delivery in progress (floating button) */
    private function riderState(?Rider $rider): ?array
    {
        if (!$rider) {
            return null;
        }
        $location = RiderLocation::firstOrCreate(['rider_id' => $rider->id], ['status' => 'offline', 'last_seen' => now()]);
        $current = RiderDeliveries::current($rider);

        // "online" but silent for 10 minutes with nothing to deliver (the app was closed, the phone
        // died, location stayed off): offline, so the rider isn't shown as available
        $autoOffline = null;
        $seen = $location->last_seen ? \Illuminate\Support\Carbon::parse($location->last_seen) : null;
        if (!$current && $location->status === 'online' && (!$seen || $seen->lt(now()->subMinutes(10)))) {
            rescue(fn () => $location->update(['status' => 'offline']), null, true);
            $location->status = 'offline';
            $autoOffline = 'no_location';
        }

        return [
            'account' => $rider->rider_account,
            'account_status' => (string) ($rider->account_status ?: 'pending'),
            'online' => in_array($location->status, ['online', 'busy'], true),
            'status' => $location->status ?: 'offline',
            'last_seen' => $seen?->toIso8601String(),
            'gps_off_since' => Cache::get(self::GPS_OFF . $rider->id),
            'auto_offline' => $autoOffline,
            'current' => $current ? $this->summary($current) + ['label' => $this->fabLabel($current)] : null,
        ];
    }

    /** the floating button's words (toast/openDeliveryMap.blade.php) */
    private function fabLabel(Delivery $d): string
    {
        return match (true) {
            in_array($d->status, RiderDeliveries::TO_CUSTOMER, true) => 'To ' . ($d->customer_name ?: 'the customer'),
            $d->status === 'dispatched' => 'Collect: ' . ($d->pickup_name ?: 'order ready'),
            $d->status === 'rider_arrived_shop' => 'At ' . ($d->pickup_name ?: 'the shop'),
            default => 'Pickup: ' . ($d->pickup_name ?: 'shop'),
        };
    }

    private function summary(Delivery $d): array
    {
        return [
            'id' => (int) $d->id,
            'number' => $d->delivery_number ?: ('#' . $d->id),
            'status' => (string) $d->status,
            'active' => in_array($d->status, RiderDeliveries::ACTIVE, true),
            'shop' => $d->pickup_name,
            'customer' => $d->customer_name,
            'distance_km' => $d->distance_km !== null ? round((float) $d->distance_km, 1) : null,
            'created_at' => $d->created_at?->toIso8601String(),
        ] + $this->earnings($d);
    }

    /** the rider pays a 10% service fee on every delivery, deducted when the payout is sent */
    public const SERVICE_RATE = 0.10;

    /**
     * What the rider gets for a delivery: the shop's delivery fee for this order
     * (order_businesses.delivery_fee), the 10% service fee and the 90% paid out to them.
     */
    private function earnings(Delivery $d): array
    {
        $fee = rescue(fn () => OrderBusiness::whereKey($d->order_id)->value('delivery_fee'), null, false);
        if ($fee === null) {
            return ['delivery_fee' => null, 'service_fee' => null, 'rider_earns' => null];
        }
        $fee = round((float) $fee, 2);
        $cut = round($fee * self::SERVICE_RATE, 2);

        return ['delivery_fee' => $fee, 'service_fee' => $cut, 'rider_earns' => round($fee - $cut, 2)];
    }

    private function lastPosition(): ?array
    {
        $rider = $this->rider();
        $here = $rider ? rescue(fn () => RiderLocation::where('rider_id', $rider->id)->latest('last_seen')->first(), null, false) : null;

        return $here && $here->latitude && $here->longitude ? ['lat' => (float) $here->latitude, 'lng' => (float) $here->longitude] : null;
    }

    private function num($v): ?float
    {
        $n = (float) $v;

        return $v !== null && $v !== '' && $n != 0.0 ? $n : null;
    }
}
