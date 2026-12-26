<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Web\Cart\CartController as WebCart;
use App\Models\Customer\Cart;
use App\Services\Cart\CartStock;
use App\Services\ShipmentService;
use App\Support\Api\MobileShape;
use App\Support\Api\MobileShops;
use Illuminate\Http\Request;

/**
 * The signed-in customer's cart. Adding, changing and removing items run the website's own
 * cart actions (Web\Cart\CartController), so stock holds, the one-shop-per-subdivision rule,
 * the delivery radius and Liquor Hub licences all work the same in the app.
 *
 *   GET    /cart               items grouped per shop (one shipment per shop), totals, holds
 *   POST   /cart/items         {type, id, quantity, replace}
 *   PATCH  /cart/items/{id}    {action: increase|decrease}
 *   DELETE /cart/items/{id}
 *   POST   /cart/shop/clear    {business_account}  every item from that shop
 *   GET    /cart/count
 */
class CartController extends ApiController
{
    public function index(ShipmentService $shipments, CartStock $stock)
    {
        $items = Cart::forCurrent()->with(['stockable', 'subdivision.shipment'])->get();

        // sold-out items leave, quantities follow the shop's stock, the rest is held again
        $sync = $stock->sync($items, true);
        $items = Cart::forCurrent()->with(['stockable', 'subdivision.shipment'])->get();

        $groups = collect($shipments->buildShipment($items))->map(fn ($s) => [
            'key' => $s['subdivision_id'] . '|' . $s['business_account'],
            'store' => ['account' => (string) $s['business_account'], 'name' => (string) $s['shop_name']],
            'subdivision' => $s['subdivision_name'],
            'delivery' => $s['info']['label'] ?? null,
            'eta' => $s['info']['eta'] ?? null,
            'subtotal' => MobileShape::money($s['subtotal']),
            'discount' => MobileShape::money($s['discount']),
            'items' => collect($s['items'])->map(fn ($item) => $this->line($item, $sync))->values(),
        ])->values();

        return $this->ok([
            'groups' => $groups,
            'count' => (int) $items->sum('quantity'),
            'subtotal' => MobileShape::money($groups->sum('subtotal')),
            'discount' => MobileShape::money($groups->sum('discount')),
            'hold_until' => $sync['holdUntil']?->toIso8601String(),
            'hold_minutes' => CartStock::holdMinutes(),
            'notes' => [
                'removed' => array_values($sync['removed']),
                'reduced' => array_map(fn ($r) => ['name' => $r[0], 'from' => $r[1], 'to' => $r[2]], array_values($sync['reduced'])),
            ],
        ]);
    }

    public function add(Request $request)
    {
        $data = $request->validate([
            'type' => ['required', 'string', 'in:' . implode(',', array_keys(MobileShops::CART_CODES))],
            'id' => ['required', 'integer', 'min:1'],
            'quantity' => ['nullable', 'integer', 'min:1', 'max:99'],
            'replace' => ['nullable', 'boolean'],
        ]);

        // the website's add-to-cart, with the field names its pages send
        $request->merge([
            'stockable_type' => $data['type'],
            'stockable_id' => (int) $data['id'],
            'subdivision_code' => MobileShops::CART_CODES[$data['type']],
            'quantity' => (int) ($data['quantity'] ?? 1),
            'replace_cart' => (bool) ($data['replace'] ?? false),
        ]);

        $response = app()->call([app(WebCart::class), 'addToCart']);

        return $this->relay($response);
    }

    public function update(Request $request, int $id)
    {
        $data = $request->validate(['action' => ['required', 'in:increase,decrease']]);
        $request->merge(['item_id' => $id, 'action' => $data['action']]);

        return $this->relay(app()->call([app(WebCart::class), 'update']));
    }

    public function remove(int $id)
    {
        return $this->relay(app(WebCart::class)->remove($id));
    }

    /** checkout's "Shop near me instead": empty one shop's items (website CartController::clearShop) */
    public function clearShop(Request $request)
    {
        return $this->relay(app()->call([app(WebCart::class), 'clearShop']));
    }

    public function count()
    {
        $rows = Cart::forCurrent()->get(['id', 'stockable_type', 'stockable_id', 'quantity']);

        return $this->ok([
            'count' => (int) $rows->sum('quantity'),
            // what is in the cart, so item cards show "- qty +" instead of "Add to cart" (like cart.js)
            'items' => $rows->map(fn ($r) => [
                'key' => self::typeKey((string) $r->stockable_type) . ':' . (int) $r->stockable_id,
                'cart_item_id' => (int) $r->id,
                'quantity' => (int) $r->quantity,
            ])->values(),
        ]);
    }

    /** the app's item type ("retail_inventory"...) for a cart row's stockable_type (an alias or a class) */
    private static function typeKey(string $type): string
    {
        if (str_contains($type, '\\') && method_exists(\Illuminate\Database\Eloquent\Relations\Relation::class, 'getMorphAlias')) {
            return (string) \Illuminate\Database\Eloquent\Relations\Relation::getMorphAlias($type);
        }

        return $type;
    }

    private function line(Cart $item, array $sync): array
    {
        $stockable = $item->stockable;

        return [
            'id' => (int) $item->id,
            'type' => (string) $item->stockable_type,
            'stockable_id' => (int) $item->stockable_id,
            'name' => (string) $item->product_name,
            'image' => $item->display_image,
            'price' => MobileShape::money($item->price),
            'discount' => MobileShape::money($stockable->discount ?? 0),
            'quantity' => (int) $item->quantity,
            'total' => MobileShape::money(($item->price ?? 0) * $item->quantity),
            'held' => (int) ($sync['held'][$item->id] ?? 0),
            'waiting' => isset($sync['waiting'][$item->id]) ? (int) $sync['waiting'][$item->id][1] : 0,
        ];
    }
}
