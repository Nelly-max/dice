<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Web\Water\WaterController as WebWater;
use App\Models\Water\Inventory;
use App\Services\DeliveryLocationService;
use App\Services\Water\WaterCatalog;
use App\Support\Api\MobileShape;
use App\Support\Api\Reuse;
use Illuminate\Http\Request;

/**
 * Water for the app, with the website's rules (App\Services\Water\WaterCatalog) and its own
 * list building and search (size and brand matching) from Web\Water\WaterController.
 *
 *   GET /water        offers (refill / bottled / truck), sizes, shops near you
 *                     ?option=refill|bottled|truck&size=20 L&store=&q=&sort=near|price|price-hi|size
 *   GET /water/{id}   one container (inventory id): its options, other sizes at the shop,
 *                     the same size from other shops
 */
class WaterController extends ApiController
{
    public function index(Request $request, WaterCatalog $catalog, DeliveryLocationService $location)
    {
        $request->validate([
            'option' => ['nullable', 'in:refill,bottled,truck'],
            'size' => ['nullable', 'string', 'max:40'],
            'store' => ['nullable', 'integer'],
            'q' => ['nullable', 'string', 'max:60'],
            'sort' => ['nullable', 'string', 'max:20'],
        ]);

        $web = app(WebWater::class);
        $loc = $location->get($request);
        $offers = Reuse::call($web, 'offers', $loc);

        if ($request->filled('option')) {
            $offers = $offers->where('option', $request->query('option'));
        }
        if ($request->filled('store')) {
            $offers = $offers->where('shop_id', (int) $request->query('store'));
        }

        $sizes = $offers->pluck('size')->filter()->unique()
            ->sortBy(fn ($s) => (float) str_replace(',', '', $s) * (str_contains($s, 'ml') ? 0.001 : 1))->values();

        if ($request->filled('size')) {
            $offers = $offers->where('size', (string) $request->query('size'));
        }

        $q = trim((string) $request->query('q', ''));
        if ($q !== '') {
            $offers = $offers->filter(fn ($o) => Reuse::call($web, 'matches', $o, $q));
        }

        $sort = in_array($request->query('sort'), ['near', 'price', 'price-hi', 'size'], true)
            ? $request->query('sort') : ($loc ? 'near' : 'price');
        $offers = Reuse::call($web, 'sorted', $offers, $sort)->values();

        $ctx = $catalog->context();

        return $this->ok([
            'offers' => $offers->take(200)->map(fn ($o) => $this->offer($o))->values(),
            'sizes' => $sizes,
            'options' => collect(config('water.options', []))->map(fn ($o, $key) => [
                'key' => $key, 'label' => $o['label'], 'short' => $o['short'], 'intro' => $o['intro'],
            ])->values(),
            'stores' => collect($ctx['inRange'])->take(12)->map(fn ($s) => MobileShape::store($s))->values(),
            'sort' => $sort,
            'delivery_eta' => config('water.delivery_eta'),
            'context' => $this->contextData($ctx),
        ]);
    }

    public function show(Request $request, int $id, WaterCatalog $catalog, DeliveryLocationService $location)
    {
        $row = Inventory::query()->sellable()->with(['container', 'business'])->find($id);
        if (!$row || !$row->business) {
            return $this->fail('This water isn’t available near your delivery location.', 404, 'not_available');
        }

        $web = app(WebWater::class);
        $loc = $location->get($request);
        $options = Reuse::call($web, 'offersFor', $row, $loc);
        if ($options->isEmpty()) {
            return $this->fail('This water isn’t for sale right now.', 404, 'not_available');
        }

        $all = Reuse::call($web, 'offers', $loc);
        $first = $options->first();
        $sameShop = $all->where('shop_account', $row->business_account)->where('id', '!=', $row->id)->values();
        $sameSize = $all->where('size', $first->size)->where('shop_account', '!=', $row->business_account)->values();

        return $this->ok([
            'id' => (int) $row->id,
            'shop' => 'water',
            'name' => $first->name,
            'brand' => $first->brand,
            'size' => $first->size,
            'container' => $first->container,
            'image' => $first->image,
            'images' => array_values(array_filter([$first->image])),
            'store' => ['account' => (string) $row->business_account, 'name' => (string) $first->shop, 'id' => (int) $first->shop_id],
            'distance_km' => $first->distance_m !== null ? round($first->distance_m / 1000, 2) : null,
            'max_quantity' => (int) config('water.max_per_item', 99),
            'options' => $options->map(fn ($o) => $this->offer($o))->values(),
            'same_store' => Reuse::call($web, 'sorted', $sameShop, 'size')->take(16)->map(fn ($o) => $this->offer($o))->values(),
            'same_size' => Reuse::call($web, 'sorted', $sameSize, $loc ? 'near' : 'price')->take(16)->map(fn ($o) => $this->offer($o))->values(),
            'delivery_eta' => config('water.delivery_eta'),
            'context' => $this->contextData($catalog->context()),
        ]);
    }

    private function offer(object $o): array
    {
        return [
            'id' => (int) $o->id,
            'shop' => 'water',
            'type' => (string) $o->type,          // water_refill | water_bottled | water_truck (cart type)
            'option' => (string) $o->option,
            'name' => (string) $o->name,
            'variant' => (string) $o->size,
            'pack_size' => $o->pack ?? null,      // bottles per pack, null = single
            'brand' => $o->brand,
            'image' => $o->image,
            'price' => MobileShape::money($o->price),
            'was' => null,
            'discount_pct' => null,
            'store' => ['account' => (string) $o->shop_account, 'name' => (string) $o->shop, 'id' => $o->shop_id ? (int) $o->shop_id : null],
            'distance_km' => $o->distance_m !== null ? round($o->distance_m / 1000, 2) : null,
            'labels' => array_values(array_filter([config("water.options.{$o->option}.card")])),
        ];
    }

    private function contextData(array $ctx): array
    {
        return [
            'has_location' => !is_null($ctx['location']),
            'out_of_range' => (bool) $ctx['outOfRange'],
            'radius_km' => round($ctx['radius'] / 1000, 1),
            'cart_store' => $ctx['cartShop'] ? ['account' => (string) $ctx['cartShop']->account, 'name' => $ctx['cartShop']->name] : null,
        ];
    }
}
