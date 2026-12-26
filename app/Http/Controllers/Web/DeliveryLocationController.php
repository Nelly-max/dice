<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Services\DeliveryLocationService;
use Illuminate\Http\Request;

class DeliveryLocationController extends Controller
{
    public function store(Request $request)
    {
        $validated = $request->validate([
            'latitude' => [
                'required',
                'numeric',
                'between:-90,90',
            ],
            'longitude' => [
                'required',
                'numeric',
                'between:-180,180',
            ],
            // what the buyer sees for this pin (shown on checkout, which can't change it)
            'address' => ['nullable', 'string', 'max:255'],
            'county' => ['nullable', 'string', 'max:120'],
            'town' => ['nullable', 'string', 'max:120'],
        ]);

        $request->session()->put('delivery_location', [
            'latitude' => (float) $validated['latitude'],
            'longitude' => (float) $validated['longitude'],
            'address' => $validated['address'] ?? null,
            'county' => $validated['county'] ?? null,
            'town' => $validated['town'] ?? null,
        ]);

        // a new pin means a new delivery cost
        $request->session()->forget('checkout.delivery');

        // signed in: the cart's location is kept on the account too (other phones and browsers)
        app(DeliveryLocationService::class)->remember($request);

        return response()->json([
            'success' => true,
            'location' => [
                'latitude' => (float) $validated['latitude'],
                'longitude' => (float) $validated['longitude'],
            ],
        ]);
    }

    public function get(Request $request)
    {
        // a signed-in customer without a pin here gets the one saved on the account
        app(DeliveryLocationService::class)->get($request);
        $location = $request->session()->get('delivery_location');

        return response()->json([
            'success' => true,
            'location' => $location,
        ]);
    }

    public function clear(Request $request)
    {
        app(DeliveryLocationService::class)->clear($request);

        return response()->json([
            'success' => true,
        ]);
    }
}