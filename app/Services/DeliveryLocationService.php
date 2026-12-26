<?php

namespace App\Services;

use App\Models\Customer\CartDeliveryLocation;
use Illuminate\Http\Request;

/**
 * The buyer's delivery location: where the cart is going.
 *
 * It lives in the session (delivery_location: latitude, longitude, address, county, town). For a
 * signed-in customer it is also saved on the account (cart_delivery_locations), like the cart
 * itself, so another phone or browser carries on with the same pin and the same shops:
 *  - a new pin (website map, the app's location) is saved on the account (remember)
 *  - a session without a pin takes the account's saved one (get -> restore)
 *  - at sign-in, a pin chosen before signing in wins, else the saved one comes back (signedIn)
 */
class DeliveryLocationService
{
    public function get(Request $request): ?array
    {
        $location = $this->valid($request->session()->get('delivery_location'));

        if (!$location && $this->restore($request)) {
            $location = $this->valid($request->session()->get('delivery_location'));
        }

        return $location ? [
            'latitude' => (float) $location['latitude'],
            'longitude' => (float) $location['longitude'],
        ] : null;
    }

    /** latitude, longitude, address, county, town (or null): what the app and checkout show */
    public function details(Request $request): ?array
    {
        if (!$this->get($request)) {
            return null;
        }

        $saved = $request->session()->get('delivery_location');

        return [
            'latitude' => (float) $saved['latitude'],
            'longitude' => (float) $saved['longitude'],
            'address' => $saved['address'] ?? null,
            'county' => $saved['county'] ?? null,
            'town' => $saved['town'] ?? null,
        ];
    }

    public function set(
        Request $request,
        float $latitude,
        float $longitude
    ): void {
        $request->session()->put('delivery_location', [
            'latitude' => $latitude,
            'longitude' => $longitude,
        ]);

        $this->remember($request);
    }

    /** the session's pin is saved on the signed-in customer's account (nothing for guests) */
    public function remember(Request $request): void
    {
        $customerId = auth('customer')->id();
        $location = $this->valid($request->session()->get('delivery_location'));

        if (!$customerId || !$location || !$this->ready()) {
            return;
        }

        try {
            CartDeliveryLocation::updateOrCreate(
                ['customer_id' => $customerId],
                [
                    'latitude' => round((float) $location['latitude'], 7),
                    'longitude' => round((float) $location['longitude'], 7),
                    'address' => isset($location['address']) ? mb_substr((string) $location['address'], 0, 255) : null,
                    'county' => isset($location['county']) ? mb_substr((string) $location['county'], 0, 120) : null,
                    'town' => isset($location['town']) ? mb_substr((string) $location['town'], 0, 120) : null,
                ]
            );
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /** right after signing in: keep the pin chosen before signing in, else bring back the saved one */
    public function signedIn(Request $request): void
    {
        if ($this->valid($request->session()->get('delivery_location'))) {
            $this->remember($request);
        } else {
            $this->restore($request);
        }
    }

    public function clear(Request $request): void
    {
        $request->session()->forget('delivery_location');

        $customerId = auth('customer')->id();
        if ($customerId && $this->ready()) {
            try {
                CartDeliveryLocation::where('customer_id', $customerId)->delete();
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }

    public function latitude(Request $request): ?float
    {
        return $this->get($request)['latitude'] ?? null;
    }

    public function longitude(Request $request): ?float
    {
        return $this->get($request)['longitude'] ?? null;
    }

    public function exists(Request $request): bool
    {
        return $this->get($request) !== null;
    }

    /** the account's saved pin into the session; true when there was one */
    private function restore(Request $request): bool
    {
        $customerId = auth('customer')->id();
        if (!$customerId || !$this->ready()) {
            return false;
        }

        try {
            $saved = CartDeliveryLocation::where('customer_id', $customerId)->first();
        } catch (\Throwable $e) {
            report($e);

            return false;
        }

        if (!$saved) {
            return false;
        }

        $request->session()->put('delivery_location', [
            'latitude' => (float) $saved->latitude,
            'longitude' => (float) $saved->longitude,
            'address' => $saved->address,
            'county' => $saved->county,
            'town' => $saved->town,
        ]);
        // a different pin means a different delivery cost
        $request->session()->forget('checkout.delivery');

        return true;
    }

    /** cart_delivery_locations exists (php artisan migrate:all); until then only the session is used */
    private function ready(): bool
    {
        static $ready = null;

        return $ready ??= \Illuminate\Support\Facades\Cache::remember(
            'cart_delivery_locations.ready',
            600,
            fn () => \Illuminate\Support\Facades\Schema::connection('customer')->hasTable('cart_delivery_locations')
        );
    }

    private function valid($location): ?array
    {
        if (
            !is_array($location) ||
            !isset($location['latitude'], $location['longitude']) ||
            !is_numeric($location['latitude']) ||
            !is_numeric($location['longitude'])
        ) {
            return null;
        }

        return $location;
    }
}
