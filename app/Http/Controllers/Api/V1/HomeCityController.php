<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Web\BookingController;
use App\Http\Controllers\Web\HomeCity\PropertyController;
use App\Services\DeliveryLocationService;
use App\Support\Api\Reuse;
use App\Support\Distance;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Home City (houses, land, offices, shops, warehouses, hostels, containers) for the app, built
 * from the website's PropertyController so the cards, prices and vacancy wording are the same.
 *
 *   GET  /home-city                 home: hero, leaflets, rows (Nearest / Homes to rent / For sale …)
 *                                   ?type=rent|sale|home|hostel|land|warehouse|container|commercial
 *                                   &q=&radius= → a results list instead
 *   GET  /home-city/property/{id}   one listing: photos, unit types with vacant units, amenities,
 *                                   charges and bills, the lister
 *   POST /home-city/property/{id}/viewing   book a viewing (signed in; BookingController@storeViewing)
 */
class HomeCityController extends ApiController
{
    /** the tiles on the website (HomeCity/home.blade.php $kinds) */
    private const KINDS = [
        'rent' => 'Homes to rent', 'sale' => 'For sale', 'hostel' => 'Hostels', 'commercial' => 'Shops & offices',
        'warehouse' => 'Warehouses', 'container' => 'Containers', 'land' => 'Land',
    ];

    public function index(Request $request, PropertyController $web, DeliveryLocationService $locations)
    {
        $request->validate([
            'type' => ['nullable', 'string', 'max:20'],
            'q' => ['nullable', 'string', 'max:60'],
            'radius' => ['nullable', 'integer'],
        ]);

        $here = $locations->get($request);
        try {
            $cards = Reuse::call($web, 'cards');
        } catch (\Throwable $e) {
            report($e);

            return $this->fail('Home City could not be loaded. Please try again.', 503, 'unavailable');
        }
        $all = collect($cards)->map(function ($c) use ($here) {
            $c = clone $c;
            $c->distance_km = $here ? Distance::km($here['latitude'], $here['longitude'], $c->latitude ?? null, $c->longitude ?? null) : null;
            return $c;
        });

        $radius = $here ? Distance::radiusFromRequest($request->query('radius')) : null;
        if ($radius) {
            $all = $all->filter(fn ($c) => $c->distance_km !== null && $c->distance_km <= $radius / 1000);
        }
        if ($here) {
            $all = $all->sortBy(fn ($c) => $c->distance_km ?? INF);
        }
        $all = $all->values();

        $type = (string) $request->query('type', '');
        $q = mb_strtolower(trim((string) $request->query('q', '')));
        $context = ['has_location' => (bool) $here, 'radius_km' => $radius ? $radius / 1000 : null, 'radii_km' => array_map(fn ($m) => $m / 1000, Distance::RADII)];

        if (isset(self::KINDS[$type]) || $q !== '') {
            $items = $all
                ->when(isset(self::KINDS[$type]), fn ($c) => $c->filter(fn ($p) => $this->matchesKind($p, $type)))
                ->when($q !== '', fn ($c) => $c->filter(fn ($p) => str_contains(mb_strtolower($p->display_title . ' ' . $p->unit_type . ' ' . $p->location . ' ' . $p->type_label), $q)))
                ->values();

            return $this->ok([
                'mode' => 'results',
                'title' => self::KINDS[$type] ?? 'Results',
                'items' => $items->map(fn ($p) => $this->card($p))->values(),
                'context' => $context,
            ]);
        }

        $section = fn (string $key, string $title, Collection $items) => $items->isEmpty() ? null : [
            'type' => 'row', 'key' => $key, 'title' => $title, 'more' => isset(self::KINDS[$key]) ? $key : null,
            'items' => $items->take(20)->map(fn ($p) => $this->card($p))->values(),
        ];
        $images = fn (string $type, string $key, ?string $title, array $list) => $list ? ['type' => $type, 'key' => $key, 'title' => $title, 'images' => $list] : null;

        return $this->ok([
            'mode' => 'home',
            'hero' => $this->media('Sliders') ?: array_map(fn ($a) => asset($a), ['img/homeCity/Hero_Banner_1.png', 'img/homeCity/Hero_Banner_2.png']),
            'kinds' => collect(self::KINDS)->map(fn ($label, $key) => ['key' => $key, 'label' => $label])->values(),
            'feed' => array_values(array_filter([
                $section('top', $here ? 'Nearest to you' : 'Top listings', $all),
                $images('leaflets', 'leaflets-1', null, $this->media('Carousel_1')),
                $section('rent', 'Homes to rent', $all->filter(fn ($p) => $this->matchesKind($p, 'rent'))),
                $section('sale', 'For sale', $all->filter(fn ($p) => $this->matchesKind($p, 'sale'))),
                $images('banners', 'banners-1', null, $this->media('StaticBanners_1')),
                $section('hostel', 'Hostels', $all->filter(fn ($p) => $this->kind($p) === 'hostel')),
                $section('commercial', 'Shops & offices', $all->filter(fn ($p) => $this->kind($p) === 'commercial')),
                $section('warehouse', 'Warehouses', $all->filter(fn ($p) => $this->kind($p) === 'warehouse')),
                $section('container', 'Containers', $all->filter(fn ($p) => $this->kind($p) === 'container')),
                $section('land', 'Land', $all->filter(fn ($p) => $this->kind($p) === 'land')),
            ])),
            'count' => $all->count(),
            'context' => $context,
        ]);
    }

    public function show(PropertyController $web, $id)
    {
        try {
            $view = $web->viewListing($id);
        } catch (\Symfony\Component\HttpKernel\Exception\NotFoundHttpException | \Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return $this->fail('This listing is no longer available.', 404, 'not_found');
        }
        $d = $view->getData();
        $property = $d['property'];
        $listing = $d['listing'];
        $lister = $listing->lister ?? null;

        $charges = rescue(fn () => $property->extraCharges()->with('extraCharge')->get(), collect(), false)
            ->filter(fn ($c) => $c->extraCharge)
            ->map(fn ($c) => ['name' => ucfirst($c->extraCharge->name), 'amount' => (float) $c->amount > 0 ? (float) $c->amount : null])->values();
        $bills = rescue(fn () => $property->bills()->with(['bill', 'billType'])->get(), collect(), false)
            ->filter(fn ($b) => $b->bill)
            ->map(fn ($b) => ['name' => ucfirst($b->bill->name), 'type' => $b->billType ? ucfirst($b->billType->type) : null])->values();

        return $this->ok([
            'id' => (int) $listing->id,
            'title' => $property->title,
            'type_label' => $property->type_label,
            'location' => $property->formatted_location,
            'latitude' => is_numeric($property->location->latitude ?? null) ? (float) $property->location->latitude : null,
            'longitude' => is_numeric($property->location->longitude ?? null) ? (float) $property->location->longitude : null,
            'description' => $property->description,
            'images' => collect($property->gallery_list ?? [])->map(fn ($i) => ['url' => $i['url'], 'label' => $i['label'] ?? null])->values(),
            'image' => $property->display_image,
            'min_price' => (float) $property->min_price,
            'max_price' => (float) $property->max_price,
            'units' => collect($property->unit_groups ?? [])->map(fn ($g) => [
                'key' => $g->key,
                'kind' => $g->kind,
                'label' => $g->label,
                'total' => (int) $g->total,
                'vacant' => (int) $g->vacant,
                'min_price' => (float) $g->min,
                'max_price' => (float) $g->max,
                'suffix' => trim((string) ($g->suffix ?? '')),
                'image' => $g->image,
                'vacancy_text' => PropertyController::vacancyText((int) $g->vacant, $g->kind === 'sale' || $property->type_label === 'For Sale'),
                'vacant_units' => collect($g->vacant_units ?? [])->map(fn ($u) => [
                    'id' => (string) $u->id, 'name' => $u->display_name ?? $u->name ?? 'Unit', 'price' => (float) ($u->price ?? 0),
                ])->values(),
            ])->values(),
            'amenities' => collect($property->amenities ?? [])->pluck('name')->filter()->values(),
            'charges' => $charges,
            'bills' => $bills,
            'lister' => $lister ? [
                'account' => (string) $listing->lister_id,
                'name' => $lister->business_name ?? $lister->name ?? 'Lister',
                'phone' => trim((string) ($lister->phone ?? '')) ?: null,
            ] : null,
            'viewing_hours' => ['from' => '07:00', 'to' => '19:00'],
        ]);
    }

    /** body: viewing_date (Y-m-d), viewing_time (H:i), unit ("<key>|<unit id>"), name, phone, email?, notes? */
    public function viewing(Request $request, $id)
    {
        $response = app()->call([app(BookingController::class), 'storeViewing'], ['id' => $id]);

        return $this->booked($response, 'Viewing requested. The lister will confirm the time.');
    }

    /** a booking redirect from the website → its reference, or the error it flashed */
    public static function bookedReference($response): ?string
    {
        if ($response instanceof RedirectResponse && preg_match('~/bookings/(BK-[A-Za-z0-9]{6})~', $response->getTargetUrl(), $m)) {
            return $m[1];
        }

        return null;
    }

    private function booked($response, string $message)
    {
        if ($ref = self::bookedReference($response)) {
            session()->forget(['_flash.new', 'success']);

            return $this->ok(['reference' => $ref, 'message' => $message], [], 201);
        }

        return $this->relay($response);
    }

    private function kind(object $p): string
    {
        return match ($p->kind ?? '') {
            'house', 'sale' => 'home',
            'hostel' => 'hostel',
            'land' => 'land',
            'warehouse' => 'warehouse',
            'container' => 'container',
            default => 'commercial',
        };
    }

    private function matchesKind(object $p, string $type): bool
    {
        $sale = ($p->type_label ?? '') === 'For Sale';

        return match ($type) {
            'rent' => !$sale && $this->kind($p) === 'home',
            'sale' => $sale,
            default => $this->kind($p) === $type,
        };
    }

    private function card(object $p): array
    {
        return [
            'id' => (int) $p->listing_id,
            'key' => $p->key,
            'unit' => $p->group,
            'title' => $p->display_title,
            'unit_type' => $p->unit_type,
            'kind' => $p->kind,
            'type_label' => $p->type_label,
            'image' => $p->display_image,
            'min_price' => (float) $p->min_price,
            'max_price' => (float) $p->max_price,
            'suffix' => trim((string) ($p->price_suffix ?? '')),
            'units_total' => (int) $p->units_total,
            'units_vacant' => (int) $p->units_vacant,
            'vacancy_text' => $p->vacancy_text ?? null,
            'location' => $p->location ?: null,
            'distance_km' => isset($p->distance_km) ? round((float) $p->distance_km, 2) : null,
            'featured' => (bool) ($p->priority ?? false),
        ];
    }

    /** pictures from {MEDIA_ROOT}/img/homeCity/<folder> (as HomeCity/home.blade.php) */
    private function media(string $folder): array
    {
        return Cache::remember("mobile.homecity.gallery.{$folder}", 300, function () use ($folder) {
            $root = (string) config('app.media_root');
            $files = $root ? (glob(rtrim($root, '/\\') . "/img/homeCity/{$folder}/*.{jpg,jpeg,png,webp,JPG,JPEG,PNG,WEBP}", GLOB_BRACE) ?: []) : [];
            natsort($files);
            $base = rtrim((string) config('app.media_url'), '/') . "/img/homeCity/{$folder}/";

            return array_values(array_map(fn ($f) => $base . rawurlencode(basename($f)), $files));
        });
    }
}
