<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Web\Airbnb\StayController;
use App\Http\Controllers\Web\BookingController;
use App\Services\DeliveryLocationService;
use App\Support\Api\Reuse;
use App\Support\Distance;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Airbnb short stays for the app, from the website's StayController (same stays, prices and
 * "units available" counts).
 *
 *   GET  /airbnb               home: hero, type tiles, rows (Near you / Featured / by type)
 *                              ?type=&q=&radius= → a results list instead
 *   GET  /airbnb/stay/{id}     one stay ("<house>-<unit type>"): photos, amenities, host, other
 *                              room types in the same house, similar and nearby stays
 *   POST /airbnb/stay/{id}/book   check_in, check_out, guests, name, phone, email?, notes?
 */
class AirbnbController extends ApiController
{
    public function index(Request $request, StayController $web, DeliveryLocationService $locations)
    {
        $request->validate(['type' => ['nullable', 'string', 'max:20'], 'q' => ['nullable', 'string', 'max:60'], 'radius' => ['nullable', 'integer']]);

        $here = $locations->get($request);
        [$all, $sample] = Reuse::call($web, 'stays', $here);
        $types = config('airbnb.types', []);

        $radius = $here ? Distance::radiusFromRequest($request->query('radius')) : null;
        $stays = $all
            ->when($radius, fn ($c) => $c->filter(fn ($s) => $s->distance_km !== null && $s->distance_km <= $radius / 1000))
            ->when($here, fn ($c) => $c->sortBy(fn ($s) => $s->distance_km ?? INF))
            ->values();

        $type = (string) $request->query('type', '');
        $q = trim((string) $request->query('q', ''));
        $context = ['has_location' => (bool) $here, 'radius_km' => $radius ? $radius / 1000 : null, 'radii_km' => array_map(fn ($m) => $m / 1000, Distance::RADII), 'sample' => (bool) $sample];
        $typeList = collect($types)->map(fn ($t, $key) => ['key' => $key, 'label' => is_array($t) ? ($t['label'] ?? $t[0] ?? $key) : (string) $t])->values();

        if (isset($types[$type]) || $q !== '') {
            $items = $stays
                ->when(isset($types[$type]), fn ($c) => $c->where('type', $type))
                ->when($q !== '', fn ($c) => Reuse::call($web, 'search', $c, $q))
                ->values();

            return $this->ok(['mode' => 'results', 'title' => $typeList->firstWhere('key', $type)['label'] ?? 'Results', 'items' => $items->map(fn ($s) => $this->card($s))->values(), 'types' => $typeList, 'context' => $context]);
        }

        $row = fn (string $key, string $title, $items, ?string $more = null) => collect($items)->isEmpty() ? null : [
            'type' => 'row', 'key' => $key, 'title' => $title, 'more' => $more, 'items' => collect($items)->take(20)->map(fn ($s) => $this->card($s))->values(),
        ];
        $feed = [
            $row('top', $here ? 'Near you' : 'Popular stays', $stays),
            $row('featured', 'Featured stays', $stays->where('featured', true)),
        ];
        foreach ($typeList as $t) {
            $feed[] = $row($t['key'], $t['label'], $stays->where('type', $t['key']), $t['key']);
        }

        return $this->ok([
            'mode' => 'home',
            'hero' => $this->media('Sliders') ?: array_map(fn ($a) => asset($a), ['img/homeCity/HOMECITY_MAIN_IMG_001.jpg', 'img/homeCity/HOMECITY_BEDROOM_001.jpg', 'img/homeCity/H001VE001.png']),
            'types' => $typeList,
            'feed' => array_values(array_filter($feed)),
            'count' => $stays->count(),
            'context' => $context,
        ]);
    }

    public function show(Request $request, StayController $web, DeliveryLocationService $locations, string $id)
    {
        [$all, $sample] = Reuse::call($web, 'stays', $locations->get($request));
        $stay = $all->first(fn ($s) => (string) $s->id === $id);
        if (!$stay) {
            return $this->fail('This stay is no longer listed.', 404, 'not_found');
        }

        $similar = $all->where('property_id', '!=', $stay->property_id)->where('type', $stay->type)->take(10)->values();
        $nearby = $all->where('property_id', '!=', $stay->property_id)
            ->sortBy(fn ($s) => Distance::km($stay->latitude, $stay->longitude, $s->latitude, $s->longitude) ?? INF)
            ->take(8)->values();

        return $this->ok($this->card($stay) + [
            'images' => array_values((array) ($stay->images ?? [])),
            'description' => $stay->description ?? '',
            'amenities' => array_values((array) ($stay->amenities ?? [])),
            'host' => ['name' => $stay->host ?? 'Host', 'phone' => $stay->host_phone ?? null],
            'latitude' => $stay->latitude,
            'longitude' => $stay->longitude,
            'vacant_units' => array_values((array) ($stay->vacant_units ?? [])),
            'siblings' => collect($stay->siblings ?? [])->map(fn ($s) => $this->card($s))->values(),
            'similar' => $similar->map(fn ($s) => $this->card($s))->values(),
            'nearby' => $nearby->map(fn ($s) => $this->card($s))->values(),
            'fees' => [
                'cleaning' => (float) config('airbnb.cleaning_fee', 0),
                'service_percent' => (float) config('airbnb.service_fee_percent', 0),
            ],
            'bookable' => !$sample && !config('airbnb.preview') && (int) $stay->units_free > 0,
            'max_nights' => 60,
        ]);
    }

    public function book(Request $request, string $id)
    {
        $response = app()->call([app(BookingController::class), 'storeStay'], ['id' => $id]);

        if ($ref = HomeCityController::bookedReference($response)) {
            session()->forget(['_flash.new', 'success']);

            return $this->ok(['reference' => $ref, 'message' => 'Booking requested. The host will confirm it soon.'], [], 201);
        }

        return $this->relay($response);
    }

    private function card(object $s): array
    {
        return [
            'id' => (string) $s->id,
            'title' => $s->title,
            'unit_name' => $s->unit_name,
            'type' => $s->type,
            'house_type' => $s->house_type ?? null,
            'area' => $s->area ?: null,
            'image' => $s->image,
            'price' => (float) $s->price,
            'price_max' => (float) ($s->price_max ?? $s->price),
            'bedrooms' => (int) ($s->bedrooms ?? 0),
            'units_total' => (int) ($s->units_total ?? 0),
            'units_free' => (int) ($s->units_free ?? 0),
            'featured' => (bool) ($s->featured ?? false),
            'rating' => $s->rating ?? null,
            'distance_km' => isset($s->distance_km) && $s->distance_km !== null ? round((float) $s->distance_km, 2) : null,
        ];
    }

    /** {MEDIA_ROOT}/img/airbnb/<folder>, if the marketing team has added pictures */
    private function media(string $folder): array
    {
        return Cache::remember("mobile.airbnb.gallery.{$folder}", 300, function () use ($folder) {
            $root = (string) config('app.media_root');
            $files = $root ? (glob(rtrim($root, '/\\') . "/img/airbnb/{$folder}/*.{jpg,jpeg,png,webp,JPG,JPEG,PNG,WEBP}", GLOB_BRACE) ?: []) : [];
            natsort($files);
            $base = rtrim((string) config('app.media_url'), '/') . "/img/airbnb/{$folder}/";

            return array_values(array_map(fn ($f) => $base . rawurlencode(basename($f)), $files));
        });
    }
}
