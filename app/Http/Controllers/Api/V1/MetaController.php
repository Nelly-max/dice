<?php

namespace App\Http\Controllers\Api\V1;

use App\Services\DeliveryLocationService;
use App\Services\SmartMarket\MediaGallery;
use App\Support\Api\MobileShops;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * App start-up and health.
 *
 *   GET /meta      versions (force update), maintenance notice, divisions + services, support, links
 *   GET /health    is the API and its main database answering (for monitoring / the app's retry)
 *   GET /location  the delivery location the server has for this phone
 */
class MetaController extends ApiController
{
    public function meta(Request $request)
    {
        $banners = [];
        try {
            $banners = array_slice(app(MediaGallery::class)->images('Sliders'), 0, 8);
        } catch (\Throwable $e) {
            report($e);
        }
        // none uploaded in the hub yet: the website home page's built-in slides (home.blade.php)
        if (! $banners) {
            $banners = array_map(fn ($u) => ['url' => asset($u), 'link' => null], [
                'img/Hero_Banner_1.png',
                'img/homeMarket/Hero_Banner_2.jpg',
                'img/homeMarket/Hero_Banner_3.jpg',
                'img/homeMarket/Hero_Banner_1.jpg',
            ]);
        }

        return $this->ok([
            'min_version' => config('mobile.min_version'),
            'latest_version' => config('mobile.latest_version'),
            'store_urls' => config('mobile.store_urls'),
            'maintenance' => (bool) config('mobile.maintenance'),
            'maintenance_message' => config('mobile.maintenance_message'),
            'services' => MobileShops::services(),
            // the website's home page: major divisions with their active subdivisions (sub_divisions, hub DB)
            'divisions' => MobileShops::divisions(),
            'divisions_failed' => MobileShops::$divisionsFailed,
            // each with what it opens when tapped (set in the hub), the app opens it in its own screens
            'banners' => array_map(fn ($b) => ['image' => $b['url'], 'link' => \App\Support\BannerLinks::forApp($b['link'] ?? null)], $banners),
            'support' => config('mobile.support'),
            'links' => config('mobile.links'),
            'currency' => 'KES',
            'server_time' => now()->toIso8601String(),
        ]);
    }

    public function health()
    {
        try {
            DB::connection('customer')->select('select 1');
            $ok = true;
        } catch (\Throwable $e) {
            report($e);
            $ok = false;
        }

        return response()->json(['ok' => $ok, 'time' => now()->toIso8601String()], $ok ? 200 : 503);
    }

    public function location(Request $request, DeliveryLocationService $service)
    {
        $saved = $request->session()->get('delivery_location');

        return $this->ok($service->get($request) ? [
            'latitude' => (float) $saved['latitude'],
            'longitude' => (float) $saved['longitude'],
            'address' => $saved['address'] ?? null,
            'county' => $saved['county'] ?? null,
            'town' => $saved['town'] ?? null,
        ] : null);
    }
}
