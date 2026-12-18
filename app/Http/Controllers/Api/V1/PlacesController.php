<?php

namespace App\Http\Controllers\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Address search for the app's delivery-location sheet: the same Google Places / Geocoding
 * lookups the website's map does in the browser (resources/js/map.js), made here so the
 * Google key stays on the server.
 *
 *   GET /places/autocomplete?q=   suggestions in Kenya: [{place_id, main, secondary, label}]
 *   GET /places/{placeId}         where a suggestion is: {latitude, longitude, address, county, town}
 *   GET /places/reverse?lat=&lng= the address at a point (the pin in the middle of the map)
 *
 * Addresses use the website's format (map.js buildAddress): "County, Town > Street".
 * When Google can't be reached the app falls back to the phone's own geocoder.
 */
class PlacesController extends ApiController
{
    public function autocomplete(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        if (mb_strlen($q) < 2) {
            return $this->ok([]);
        }

        $body = $this->google('place/autocomplete/json', [
            'input' => $q,
            'components' => 'country:ke',
            'sessiontoken' => substr((string) $request->query('session', ''), 0, 64) ?: null,
        ]);
        if ($body === null) {
            return $this->fail('Address search is not available right now.', 503, 'places_unavailable');
        }

        return $this->ok(collect($body['predictions'] ?? [])->take(6)->map(fn ($p) => [
            'place_id' => $p['place_id'],
            'main' => $p['structured_formatting']['main_text'] ?? $p['description'],
            'secondary' => $p['structured_formatting']['secondary_text'] ?? null,
            'label' => $p['description'],
        ])->values());
    }

    public function place(string $placeId)
    {
        $body = $this->google('geocode/json', ['place_id' => $placeId]);
        $result = $body['results'][0] ?? null;
        if (!$result) {
            return $this->fail('We could not open that place. Try another one.', $body === null ? 503 : 404, 'place_not_found');
        }

        return $this->ok($this->shape($result));
    }

    public function reverse(Request $request)
    {
        $lat = (float) $request->query('lat');
        $lng = (float) $request->query('lng');
        if (!$lat || !$lng || abs($lat) > 90 || abs($lng) > 180) {
            return $this->fail('Choose a point on the map.', 422, 'invalid_point');
        }

        // nearby pins share an answer for a while (~10 m)
        $key = sprintf('places.reverse.%.4f.%.4f', $lat, $lng);
        $body = Cache::remember($key, 3600, fn () => $this->google('geocode/json', ['latlng' => "{$lat},{$lng}"]));
        $result = $body['results'][0] ?? null;
        if (!$result) {
            Cache::forget($key);

            return $this->fail('We could not find the address here.', $body === null ? 503 : 404, 'address_not_found');
        }

        return $this->ok(['latitude' => $lat, 'longitude' => $lng] + $this->shape($result));
    }

    /** one Google Maps web-service call; null when it can't be used (no key, refused, offline) */
    private function google(string $path, array $params): ?array
    {
        // the server key (config/services.php google_maps.server_key): a browser key restricted to
        // the website's addresses is refused when PHP calls Google
        $key = (string) (config('services.google_maps.server_key') ?: config('services.google_maps.api_key'));
        if ($key === '') {
            return null;
        }

        try {
            $response = Http::timeout(8)->get('https://maps.googleapis.com/maps/api/' . $path, array_filter($params + ['key' => $key, 'region' => 'ke'], fn ($v) => $v !== null));
            $body = $response->json();
            $status = $body['status'] ?? 'ERROR';
            if (!$response->ok() || !in_array($status, ['OK', 'ZERO_RESULTS'], true)) {
                report(new \RuntimeException('Google Maps ' . $path . ': ' . $status . ' ' . ($body['error_message'] ?? '')));

                return null;
            }

            return $body;
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }

    /** the website's address format (map.js buildAddress) */
    private function shape(array $result): array
    {
        $parts = $result['address_components'] ?? [];
        $get = function (string ...$types) use ($parts) {
            foreach ($types as $type) {
                foreach ($parts as $c) {
                    if (in_array($type, $c['types'] ?? [], true)) {
                        return $c['long_name'];
                    }
                }
            }

            return '';
        };

        $county = $get('administrative_area_level_2') ?: $get('administrative_area_level_1');
        $town = $get('postal_town') ?: $get('locality') ?: $get('administrative_area_level_3') ?: $get('administrative_area_level_4') ?: $get('sublocality_level_1') ?: $get('sublocality');
        $street = $get('premise') ?: $get('subpremise') ?: $get('point_of_interest') ?: $get('establishment') ?: $get('route');

        $full = implode(', ', array_filter([$county, $town !== $county ? $town : null]));
        if ($street) {
            $full .= ($full !== '' ? ' > ' : '') . $street;
        }

        return [
            'latitude' => (float) ($result['geometry']['location']['lat'] ?? 0),
            'longitude' => (float) ($result['geometry']['location']['lng'] ?? 0),
            'address' => $full !== '' ? $full : ($result['formatted_address'] ?? null),
            'county' => $county ?: null,
            'town' => $town ?: null,
            'street' => $street ?: null,
        ];
    }
}
