<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Web\CookingGas\GasPagesController;
use App\Models\CookingGas\BusinessGasInventory;
use App\Models\CookingGas\GasQntImage;
use App\Services\CookingGas\GasCatalog;
use App\Services\DeliveryLocationService;
use App\Support\Api\MobileShape;
use App\Support\Api\Reuse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Cooking Gas for the app, with the website's rules (App\Services\CookingGas\GasCatalog):
 * open, subscribed shops; within the delivery radius; one gas shop per cart; refills in stock.
 *
 *   GET /gas            refills (one row per shop + brand + size), brands, sizes, shops near you
 *                       ?brand=&size=&store=&sort=near|price|price-hi|brand
 *   GET /gas/{id}       one refill (business_gas_inventory id), its other sizes and other shops
 */
class GasController extends ApiController
{
    public function index(Request $request, GasCatalog $catalog, DeliveryLocationService $location)
    {
        $request->validate([
            'brand' => ['nullable', 'integer'],
            'size' => ['nullable', 'integer'],
            'store' => ['nullable', 'integer'],
            'sort' => ['nullable', 'string', 'max:20'],
        ]);

        $loc = $location->get($request);
        $pages = app(GasPagesController::class);
        $rows = Reuse::call($pages, 'withDistance', Reuse::call($pages, 'stock')->get(), $loc);

        $brands = $rows->pluck('cylinder')->filter()->unique('id')->sortBy('brand_name')->values();
        $sizes = $rows->pluck('quantity')->filter()->unique('id')->sortBy(fn ($q) => (float) $q->quantity)->values();

        if ($request->filled('brand')) {
            $rows = $rows->where('gas_cylinder_id', (int) $request->query('brand'));
        }
        if ($request->filled('size')) {
            $rows = $rows->where('gas_quantity_id', (int) $request->query('size'));
        }
        if ($request->filled('store')) {
            $rows = $rows->where('business_id', (int) $request->query('store'));
        }

        $sort = in_array($request->query('sort'), ['near', 'price', 'price-hi', 'brand'], true)
            ? $request->query('sort') : ($loc ? 'near' : 'price');
        $rows = Reuse::call($pages, 'withImages', Reuse::call($pages, 'sorted', $rows, $sort)->values());

        $ctx = $catalog->context();

        return $this->ok([
            'refills' => $rows->take(200)->map(fn ($r) => $this->refill($r))->values(),
            'brands' => $brands->map(fn ($b) => ['id' => (int) $b->id, 'name' => $b->brand_name])->values(),
            'sizes' => $sizes->map(fn ($q) => ['id' => (int) $q->id, 'label' => $this->sizeLabel($q->quantity)])->values(),
            'stores' => collect($ctx['inRange'])->take(12)->map(fn ($s) => MobileShape::store($s))->values(),
            'sort' => $sort,
            'context' => $this->contextData($ctx),
        ]);
    }

    public function show(Request $request, int $id, GasCatalog $catalog, DeliveryLocationService $location)
    {
        $stock = BusinessGasInventory::query()->sellable()
            ->with(['cylinder:id,brand_name', 'quantity:id,quantity', 'business:id,name,account,latitude,longitude'])
            ->find($id);

        if (!$stock || !$stock->business) {
            return $this->fail('This gas refill isn’t available near your delivery location.', 404, 'not_available');
        }

        $loc = $location->get($request);
        $image = fn ($cyl, $qty) => $this->image(GasQntImage::query()
            ->where('gas_cylinder_id', $cyl)->where('quantity_id', $qty)->value('image_path'));

        // other sizes of the same brand at this shop
        $sizes = BusinessGasInventory::query()->sellable()
            ->where('business_id', $stock->business_id)
            ->where('gas_cylinder_id', $stock->gas_cylinder_id)
            ->with('quantity:id,quantity')
            ->orderBy('gas_quantity_id')
            ->get()
            ->unique('gas_quantity_id')
            ->map(fn ($s) => [
                'id' => (int) $s->id,
                'variant' => $this->sizeLabel($s->quantity->quantity ?? ''),
                'price' => MobileShape::money($s->refill_price),
                'was' => null,
                // the picture of that brand + size, for the thumbnails under the main picture
                'image' => $image($s->gas_cylinder_id, $s->gas_quantity_id),
            ])->values();

        // the same refill from other shops this buyer can order from
        $others = BusinessGasInventory::query()->sellable()
            ->where('gas_cylinder_id', $stock->gas_cylinder_id)
            ->where('gas_quantity_id', $stock->gas_quantity_id)
            ->where('business_id', '!=', $stock->business_id)
            ->with('business:id,name,account,latitude,longitude')
            ->orderBy('refill_price')
            ->limit(10)
            ->get()
            ->map(fn ($s) => [
                'id' => (int) $s->id,
                'store' => $s->business->name ?? 'Gas shop',
                'price' => MobileShape::money($s->refill_price),
                'distance_km' => $loc && $s->business ? $this->km($catalog->metres($loc, $s->business)) : null,
            ])->values();

        $name = trim(($stock->cylinder->brand_name ?? 'Gas') . ' ' . $this->sizeLabel($stock->quantity->quantity ?? '') . ' refill');
        $img = $image($stock->gas_cylinder_id, $stock->gas_quantity_id);

        return $this->ok([
            'id' => (int) $stock->id,
            'shop' => 'gas',
            'type' => 'cooking_gas_stock',
            'name' => $name,
            'variant' => $this->sizeLabel($stock->quantity->quantity ?? ''),
            'brand' => $stock->cylinder->brand_name ?? null,
            'image' => $img,
            'images' => array_values(array_filter([$img])),
            'price' => MobileShape::money($stock->refill_price),
            'was' => null,
            'discount_pct' => null,
            'complete_price' => $stock->complete_price ? MobileShape::money($stock->complete_price) : null,
            'stock' => (int) $stock->filled_cylinders,
            'max_quantity' => max(1, min(10, (int) $stock->filled_cylinders)),
            'store' => ['account' => (string) $stock->business->account, 'name' => (string) $stock->business->name, 'id' => (int) $stock->business_id],
            'distance_km' => $loc ? $this->km($catalog->metres($loc, $stock->business)) : null,
            'description' => 'Swap your empty ' . ($stock->cylinder->brand_name ?? '') . ' cylinder for a full one, delivered by a rider from ' . $stock->business->name . '. Have your empty cylinder ready.',
            'sizes' => $sizes,
            'other_stores' => $others,
            'labels' => [],
            'related' => [],
            'context' => $this->contextData($catalog->context()),
        ]);
    }

    private function refill(object $r): array
    {
        $size = $this->sizeLabel($r->quantity->quantity ?? '');
        $brand = $r->cylinder->brand_name ?? 'Gas';

        return [
            'id' => (int) $r->id,
            'shop' => 'gas',
            'type' => 'cooking_gas_stock',
            'name' => trim("{$brand} {$size} refill"),
            'variant' => $size,
            'brand' => $brand,
            'image' => $this->image($r->image ?? null),
            'price' => MobileShape::money($r->min_price),
            'was' => null,
            'discount_pct' => null,
            'store' => ['account' => (string) ($r->business->account ?? ''), 'name' => (string) ($r->business->name ?? 'Gas shop'), 'id' => (int) $r->business_id],
            'distance_km' => isset($r->distance_m) ? $this->km($r->distance_m) : null,
            'labels' => [],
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

    private function sizeLabel($q): string
    {
        $q = trim((string) $q);

        if (!is_numeric($q)) {
            return $q;
        }

        return (str_contains($q, '.') ? rtrim(rtrim($q, '0'), '.') : $q) . ' kg';
    }

    private function km(?int $m): ?float
    {
        return $m === null ? null : round($m / 1000, 2);
    }

    /** same address as the website's gas cards: MEDIA_URL / image_path */
    private function image(?string $path): ?string
    {
        return $path ? rtrim((string) config('app.media_url'), '/') . '/' . ltrim($path, '/') : null;
    }
}
