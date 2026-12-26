<?php

namespace App\Http\Middleware;

use App\Models\Customer\ApiCustomer;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Every /api/v1 request from the mobile app.
 *
 * The website keeps the buyer's state in its session: the delivery location, the checkout
 * selection and quote, and (through auth('customer')) the cart. The app reuses exactly that
 * code, so each phone gets its own server-side session:
 *
 *  - X-Device-Id (a random id the app makes once and keeps in secure storage) picks the
 *    session: its id is a hash of the device id and APP_KEY, so it can't be guessed from the
 *    header and never travels as a cookie
 *  - X-Latitude / X-Longitude (+ optional X-Address, X-County, X-Town) keep the session's
 *    delivery location in step with the one chosen in the app
 *  - a valid bearer token (Sanctum) signs the person in on the website's 'customer' guard for
 *    this request only, so Cart::forCurrent(), checkout and payments see the same customer
 *
 * The session is saved when the response leaves. Requests always ask for JSON.
 */
class MobileSession
{
    public const DEVICE_HEADER = 'X-Device-Id';

    public function handle(Request $request, Closure $next): Response
    {
        // JSON answers (validation errors, 404s, exceptions) for everything under /api
        $request->headers->set('Accept', 'application/json');

        $device = (string) $request->header(self::DEVICE_HEADER, '');
        if (!preg_match('/^[A-Za-z0-9-]{16,64}$/', $device)) {
            return response()->json([
                'message' => 'Please update the Smart Market app.',
                'code' => 'device_id_missing',
            ], 400);
        }
        $request->attributes->set('mobile_device', $device);

        // one server-side session per phone (same store and driver as the website)
        $session = app('session')->driver();
        $session->setId(sha1('mobile|' . $device . '|' . config('app.key')));
        $session->start();
        $request->setLaravelSession($session);

        $newPin = $this->syncLocation($request);

        // signed in with a token: the website's customer guard sees the same person
        // (until Laravel Sanctum is installed - composer require laravel/sanctum - nobody is signed in
        // on the app, but browsing works)
        $user = class_exists(\Laravel\Sanctum\Sanctum::class) ? Auth::guard('sanctum')->user() : null;
        if ($user instanceof ApiCustomer) {
            if ($user->status !== 'active' || $user->trashed()) {
                $user->currentAccessToken()?->delete();

                return response()->json([
                    'message' => 'This account is not active. Please contact Smart Market.',
                    'code' => 'account_inactive',
                ], 401);
            }
            Auth::guard('customer')->setUser($user);

            // the app's new pin is the cart's location on the account too (DeliveryLocationService)
            if ($newPin) {
                app(\App\Services\DeliveryLocationService::class)->remember($request);
            }
        }

        try {
            $response = $next($request);
        } finally {
            $session->save();
        }

        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }

    /**
     * the app's chosen delivery location (headers) becomes the session's delivery_location;
     * true when the pin is new. "none" (the phone has no pin): the session's goes, and a
     * signed-in customer's saved one is used instead (DeliveryLocationService::get).
     */
    private function syncLocation(Request $request): bool
    {
        $lat = $request->header('X-Latitude');
        $lng = $request->header('X-Longitude');

        if ($lat === 'none') {
            // the person cleared their location in the app
            $request->session()->forget(['delivery_location', 'checkout.delivery']);

            return false;
        }

        if (!is_numeric($lat) || !is_numeric($lng) || abs((float) $lat) > 90 || abs((float) $lng) > 180) {
            return false;
        }

        $lat = round((float) $lat, 7);
        $lng = round((float) $lng, 7);
        $saved = $request->session()->get('delivery_location');
        $label = fn (string $h) => ($v = trim(rawurldecode((string) $request->header($h, '')))) !== '' ? mb_substr($v, 0, 255) : null;

        $same = is_array($saved)
            && isset($saved['latitude'], $saved['longitude'])
            && round((float) $saved['latitude'], 7) === $lat
            && round((float) $saved['longitude'], 7) === $lng;

        if ($same && !$request->hasHeader('X-Address')) {
            return false;
        }

        $request->session()->put('delivery_location', [
            'latitude' => $lat,
            'longitude' => $lng,
            'address' => $label('X-Address') ?? ($same ? ($saved['address'] ?? null) : null),
            'county' => $label('X-County') ?? ($same ? ($saved['county'] ?? null) : null),
            'town' => $label('X-Town') ?? ($same ? ($saved['town'] ?? null) : null),
        ]);

        if (!$same) {
            // a new pin means a new delivery cost (same as DeliveryLocationController)
            $request->session()->forget('checkout.delivery');
        }

        return !$same;
    }
}
