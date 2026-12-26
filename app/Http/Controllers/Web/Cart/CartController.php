<?php

namespace App\Http\Controllers\Web\Cart;

use App\Http\Controllers\Controller;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;

use App\Models\Customer\Cart;
use App\Models\Customer\ItemReservation;
use App\Models\CookingGas\BusinessGasInventory;
use App\Models\HomeMarket\RetailInventory;
use App\Models\SubDivision; 

use App\Services\DeliveryLocationService;
use App\Services\ShipmentService;
use App\Services\Cart\CartStock;
use App\Services\HomeMarket\ShopDiscovery;
use App\Support\CartRange;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
class CartController extends Controller
{

// private function buildShipments($cartItems)
// {
//     // =====================================================
//     // SHIPMENT TYPES
//     // =====================================================
//     $shipmentTypes = DB::table('shipment_types')
//         ->get()
//         ->keyBy('id');

//     $shipmentInfo = [
//         'quick' => [
//             'icon' => 'ri-e-bike-2-line',
//             'label' => 'Quick in 10 - 50 Mins'
//         ],
//         'standard' => [
//             'icon' => 'ri-truck-line',
//             'label' => 'Standard delivery'
//         ],
//         'specific_shop' => [
//             'icon' => 'ri-riding-line',
//             'label' => 'Order to specific shop'
//         ]
//     ];

//     // =====================================================
//     // LOAD SUBDIVISION CONNECTIONS
//     // =====================================================
//     $connections = DB::table('sub_divisions')
//         ->pluck('db_connection', 'id');

//     $businessCache = [];

//     // =====================================================
//     // GROUP BY SHIPMENT TYPE
//     // =====================================================
//     $groupedByType = $cartItems->groupBy('shipment_type_id');

//     $shipments = [];

//     foreach ($groupedByType as $typeId => $items) {

//         $typeRule = $shipmentTypes->get($typeId);

//         $typeName = strtolower($typeRule->name ?? 'standard');

//         $minAmount = $typeRule->min_amount ?? 0;

//         $timeRange = [
//             'from' => $typeRule->time1 ?? null,
//             'to'   => $typeRule->time2 ?? null,
//         ];

//         $groupItems = collect();
//         $singleItems = collect();

//         foreach ($items as $item) {

//             $consignment = strtolower(
//                 $item->subdivision?->shipment?->consignment ?? 'group'
//             );

//             if ($consignment === 'single') {
//                 $singleItems->push($item);
//             } else {
//                 $groupItems->push($item);
//             }
//         }

//         if ($groupItems->isNotEmpty()) {

//             $shipments["group_{$typeId}"] = [
//                 'shipment_type_id' => $typeId,
//                 'shipment_type' => $typeName,
//                 'mode' => 'group',
//                 'subdivision' => null,
//                 'min_amount' => $minAmount,
//                 'time_range' => $timeRange,
//                 'items' => $groupItems,
//             ];
//         }

//         foreach ($singleItems as $item) {

//             $shipments["single_{$typeId}_{$item->id}"] = [
//                 'shipment_type_id' => $typeId,
//                 'shipment_type' => $typeName,
//                 'mode' => 'single',
//                 'subdivision' => $item->subdivision,
//                 'min_amount' => $minAmount,
//                 'time_range' => $timeRange,
//                 'items' => collect([$item]),
//             ];
//         }
//     }

//     // =====================================================
//     // FORMAT SHIPMENTS
//     // =====================================================
//     $formattedShipments = [];
//     $shipmentNumber = 1;

//     foreach ($shipments as $shipment) {

//         $items = $shipment['items'];

//         $subtotal = $items->sum(function ($item) {
//             return ($item->price ?? 0) * $item->quantity;
//         });

//         $typeName = $shipment['shipment_type'];

//         foreach ($items as $item) {

//             $dbConn = $connections[$item->sub_division_id] ?? 'mysql';

//             if (!isset($businessCache[$item->sub_division_id])) {

//                 $businessCache[$item->sub_division_id] = DB::connection($dbConn)
//                     ->table('business')
//                     ->where('subdivision_id', $item->sub_division_id)
//                     ->select('name', 'latitude', 'longitude')
//                     ->first();
//             }

//             $business = $businessCache[$item->sub_division_id];

//             $item->explicit_db_connection = $dbConn;
//             $item->explicit_biz_name = $business?->name;
//             $item->explicit_latitude = $business?->latitude;
//             $item->explicit_longitude = $business?->longitude;
//         }

//         $formattedShipments[] = [
//             'number' => $shipmentNumber,
//             'title' => 'Shipment ' . $shipmentNumber,

//             'shipment_type' => $typeName,
//             'shipment_type_id' => $shipment['shipment_type_id'],

//             'info' => $shipmentInfo[$typeName] ?? [
//                 'icon' => 'ri-package-line',
//                 'label' => ucfirst($typeName)
//             ],

//             'mode' => $shipment['mode'],
//             'subdivision' => $shipment['subdivision'],

//             'min_amount' => $shipment['min_amount'],
//             'time_range' => $shipment['time_range'],

//             'items' => $items,

//             'item_count' => $items->count(),
//             'total_quantity' => $items->sum('quantity'),

//             'subtotal' => $subtotal,
//         ];

//         $shipmentNumber++;
//     }

//     return $formattedShipments;
// }

protected ShipmentService $shipmentService;

    public function __construct(ShipmentService $shipmentService)
    {
        $this->shipmentService = $shipmentService;
    }

    // View cart
    public function view()
    {
        $cartItems = Cart::forCurrent()
            ->with(['stockable', 'subdivision.shipment'])
            ->get();

        // =====================================================
        // STOCK AND HOLDS (App\Services\Cart\CartStock)
        // =====================================================
        // Sold out items leave the cart, quantities follow what the shop has now, and what
        // is left is held for this buyer for another few minutes.
        $stock = app(CartStock::class)->sync($cartItems, true);

        // Reload cart after any updates/deletes
        $cartItems = Cart::forCurrent()
            ->with(['stockable', 'subdivision.shipment'])
            ->get();

        // =====================================================
        // BUILD SHIPMENTS
        // =====================================================
        // $formattedShipments = $this->buildShipments($cartItems);
        $formattedShipments = $this->shipmentService->buildShipment($cartItems);

        // =====================================================
        // CHECK IF CART EXPIRED
        // =====================================================
        $expired = false;

        if ($cartItems->isEmpty()) {

            $expired = Cart::where(function ($query) {

                if (auth('customer')->check()) {
                    $query->where('user_id', auth('customer')->id());
                } else {
                    $query->where('session_id', session()->getId());
                }

            })->exists();
        }

        // =====================================================
        // TOTAL
        // =====================================================
        $total = collect($formattedShipments)->sum('subtotal');

        // empty cart: premium-listing items from the subdivision the customer came from
        $picks = $cartItems->isEmpty()
            ? app(\App\Services\CartPicks::class)->forShopping(
                session(\App\Http\Middleware\RememberShoppingSubdivision::KEY),
                request()
            )
            : collect();

        return view('Cart.cart', [
            'cartItems' => $cartItems,
            'shipments' => $formattedShipments,
            'total' => $total,
            'expired' => $expired,
            'picks' => $picks,
            'stock' => $stock,
            'holdMinutes' => CartStock::holdMinutes(),
            'signature' => CartStock::signature($cartItems),
        ]);
    }

    /**
     * The cart page asks every half minute (resources/js/cart-hold.js): did a shop sell out or
     * lower its stock? Brings the cart in line but does not hold it again (only shopping does).
     * Route: GET /cart/status
     */
    public function status(Request $request)
    {
        $items = Cart::forCurrent()->with('stockable')->get();
        $stock = app(CartStock::class)->sync($items, false);
        $items = Cart::forCurrent()->get(['id', 'quantity']);

        // the page reloads when something changed: tell it what, on that next page
        if ($stock['removed'] || $stock['reduced']) {
            session()->flash('cart_stock_notes', ['removed' => $stock['removed'], 'reduced' => $stock['reduced']]);
        }

        return response()->json([
            'signature' => CartStock::signature($items),
            'changed' => $stock['changed'],
            'cart_count' => (int) $items->sum('quantity'),
            'hold_until' => $stock['holdUntil']?->toIso8601String(),
            'removed' => $stock['removed'],
            'reduced' => $stock['reduced'],
        ]);
    }


    private function getAvailableStock($stockable): int
    {
        if (!$stockable) {
            return 0;
        }

        // models that know their own stock (Water: made to order, no stock column)
        if ($stockable instanceof \App\Models\Water\Inventory) {
            return (int) $stockable->availableStock();
        }

        /*
        |--------------------------------------------------------------------------
        | Cooking Gas
        |--------------------------------------------------------------------------
        */
        if ($stockable instanceof BusinessGasInventory) {
            return (int) ($stockable->filled_cylinders ?? 0);
        }

        /*
        |--------------------------------------------------------------------------
        | Home Market
        |--------------------------------------------------------------------------
        */
        if ($stockable instanceof RetailInventory) {
            return (int) ($stockable->stock_available ?? 0);
        }

        /*
        |--------------------------------------------------------------------------
        | Generic Fallback
        |--------------------------------------------------------------------------
        */
        if (isset($stockable->stock_available)) {
            return (int) $stockable->stock_available;
        }

        return 0;
    }

    // Update quantity (form submission)
    /**
     * Remove an item from the cart (the bin button on the cart page).
     * Route: DELETE /cart/remove/{id}
     */
    public function remove($id)
    {
        $item = Cart::forCurrent()->where('id', $id)->first();

        if (!$item) {
            return response()->json([
                'success' => false,
                'message' => 'Item not found',
            ], 404);
        }

        DB::transaction(function () use ($item) {
            ItemReservation::where('cart_id', $item->id)->delete();
            $item->delete();
        });

        return response()->json([
            'success' => true,
            'deleted' => true,
            'cart_count' => Cart::forCurrent()->sum('quantity'),
        ]);
    }

    /**
     * Empty everything from one shop (checkout's "Shop near me instead" when the delivery
     * location has moved too far from that shop). Other shops' items stay.
     * Route: POST /cart/shop/clear {business_account}
     */
    public function clearShop(Request $request)
    {
        $data = $request->validate([
            'business_account' => ['required', 'string', 'max:64'],
        ]);

        $ids = Cart::forCurrent()->where('business_account', $data['business_account'])->pluck('id');

        DB::transaction(function () use ($ids) {
            ItemReservation::whereIn('cart_id', $ids)->delete();
            Cart::whereIn('id', $ids)->delete();
        });

        // a cheaper quote must not linger for the removed items
        $request->session()->forget(['checkout.delivery', 'checkout.shipment', 'checkout.shipments']);

        return response()->json([
            'success' => true,
            'removed' => $ids->count(),
            'cart_count' => Cart::forCurrent()->sum('quantity'),
        ]);
    }

    public function update(Request $request)
    {
        $request->validate([
            'item_id' => 'required|integer',
            'action'  => 'required|in:increase,decrease',
        ]);

        $item = Cart::forCurrent()
            ->with('stockable')
            ->where('id', $request->item_id)
            ->first();

        if (!$item) {
            return response()->json([
                'success' => false,
                'message' => 'Item not found'
            ], 404);
        }

        DB::beginTransaction();

        try {

            $quantity = $item->quantity;

            if ($request->action === 'increase') {

                // the shop's stock now, less what other buyers are holding
                $available = app(CartStock::class)->free($item);

                if (($quantity + 1) > $available) {

                    DB::rollBack();

                    return response()->json([
                        'success' => false,
                        'message' => 'Only ' . $available . ' item(s) available.'
                    ], 422);
                }

                $quantity++;
            }

            if ($request->action === 'decrease') {
                $quantity--;
            }

            /*
            |--------------------------------------------------------------------------
            | DELETE ITEM
            |--------------------------------------------------------------------------
            */

            if ($quantity <= 0) {

                ItemReservation::where(
                    'cart_id',
                    $item->id
                )->delete();

                $item->delete();

                DB::commit();

                return response()->json([
                    'success' => true,
                    'deleted' => true,
                    'cart_count' => Cart::forCurrent()->sum('quantity')
                ]);
            }

            /*
            |--------------------------------------------------------------------------
            | UPDATE CART
            |--------------------------------------------------------------------------
            */

            $item->update([
                'quantity' => $quantity
            ]);

            /*
            |--------------------------------------------------------------------------
            | UPDATE RESERVATION
            |--------------------------------------------------------------------------
            */

            app(CartStock::class)->hold($item);

            DB::commit();

            return response()->json([
                'success' => true,
                'quantity' => $quantity,
                'cart_count' => Cart::forCurrent()->sum('quantity'),
                'expires_at' => now()->addMinutes(CartStock::holdMinutes())->toIso8601String(),
            ]);

        } catch (\Throwable $e) {

            DB::rollBack();

            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Unable to update cart.'
            ], 500);
        }
    }

    // Add to cart
    /**
     * The page of the shop selling an item, by subdivision (homemarket, liquorhub, glamroom,
     * farmmarket by account; cookinggas, water by business id). Null when there is none.
     */
    private function shopUrlFor(?string $code, ?string $account): ?string
    {
        if (!$code || !$account) return null;

        try {
            return match ($code) {
                'homemarket' => route('homemarket.shop', $account),
                'liquorhub'  => route('liquorhub.shop', $account),
                'glamroom'   => route('glamroom.shop', $account),
                'farmmarket' => route('farmmarket.shop', $account),
                'cookinggas', 'gas', 'water' => (function () use ($code, $account) {
                    $connection = $code === 'water' ? 'water' : 'cookinggas';
                    $id = DB::connection($connection)->table('business')->where('account', $account)->value('id');
                    return $id ? route($code === 'water' ? 'water.shop' : 'gas.shop', $id) : null;
                })(),
                default => null,
            };
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Add an item. One buyer's adds run one at a time (a short lock on the cart owner), so two
     * quick taps on items from two different shops can never both pass the one-shop check.
     */
    public function addToCart(Request $request, DeliveryLocationService $locationService)
    {
        $owner = auth('customer')->id() ? 'u' . auth('customer')->id() : 's' . $request->session()->getId();
        $lock = Cache::lock('cart-add:' . sha1($owner), 15);

        try {
            $lock->block(8);
        } catch (LockTimeoutException) {
            return response()->json([
                'success' => false,
                'code' => 'busy',
                'message' => 'Still adding your last item. Please try again.',
            ], 429);
        }

        try {
            return $this->addToCartNow($request, $locationService);
        } finally {
            $lock->release();
        }
    }

    private function addToCartNow(Request $request, DeliveryLocationService $locationService)
    {
    DB::beginTransaction();

    try {

        $request->validate([
            'stockable_id'     => 'required|integer',
            'stockable_type'   => 'required|string',
            'business_account' => 'nullable|string',
            'subdivision_code' => 'required|string',
            'quantity'         => 'required|integer|min:1|max:99',
            'shipment_type'    => 'nullable|string',
            'replace_cart'     => 'nullable|boolean',
        ]);

        $userId = auth('customer')->id();
        $sessionId = $request->session()->getId();

        /*
        |--------------------------------------------------------------------------
        | Delivery Location Required
        |--------------------------------------------------------------------------
        |
        | Nothing can be added to the cart until the buyer has told us where
        | the order is going. Enforced here, not only in the browser.
        |
        */

        $location = $locationService->get($request);

        if (!$location) {
            DB::rollBack();

            return response()->json([
                'success' => false,
                'code'    => 'location_required',
                'message' => 'Please set your delivery location before adding items to your cart.',
            ], 422);
        }

        /*
        |--------------------------------------------------------------------------
        | Resolve Stockable Class
        |--------------------------------------------------------------------------
        */

        $map = config('stockables');

        $typeKey = $request->stockable_type;

        if (!isset($map[$typeKey])) {
            DB::rollBack();

            return response()->json([
                'success' => false,
                'message' => 'Invalid stockable type'
            ], 400);
        }

        $productClass = $map[$typeKey];

        if (!method_exists($productClass, 'resolveById')) {
            DB::rollBack();

            return response()->json([
                'success' => false,
                'message' => 'Model missing resolveById method'
            ], 500);
        }

        $product = $productClass::resolveById(
            $request->stockable_id
        );

        if (!$product) {
            DB::rollBack();

            return response()->json([
                'success' => false,
                'message' => 'Product not found'
            ], 404);
        }

        /*
        |--------------------------------------------------------------------------
        | Business Account
        |--------------------------------------------------------------------------
        */

        $businessAccount = $request->business_account;

        if (!$businessAccount) {

            if (method_exists($product, 'getBusinessAccount')) {
                $businessAccount = $product->getBusinessAccount();
            }

            if (!$businessAccount && isset($product->business_account)) {
                $businessAccount = $product->business_account;
            }

            if (!$businessAccount && isset($product->business)) {
                $businessAccount =
                    $product->business->account
                    ?? $product->business->business_account
                    ?? null;
            }
        }

        /*
        |--------------------------------------------------------------------------
        | Make Sure Product Has A Shop
        |--------------------------------------------------------------------------
        */

        if (!$businessAccount) {

            DB::rollBack();

            return response()->json([
                'success' => false,
                'message' => 'Unable to determine the shop for this item.'
            ], 422);
        }

        /*
        |--------------------------------------------------------------------------
        | Shop Must Be Within Delivery Range
        |--------------------------------------------------------------------------
        */

        // each subdivision's shops live in their own database (App\Support\CartRange)
        $rangeCheck = CartRange::checker($typeKey);
        $maxRadius = CartRange::radius($typeKey);

        if (
            $rangeCheck &&
            !$rangeCheck->shopInRange(
                $businessAccount,
                $location['latitude'],
                $location['longitude']
            )
        ) {
            DB::rollBack();

            return response()->json([
                'success' => false,
                'code'    => 'out_of_range',
                'message' => 'This shop is more than '
                    . ($maxRadius / 1000)
                    . ' km from your delivery location.',
            ], 422);
        }

        // Liquor Hub: the shop must hold a liquor licence Smart Market verified that hasn't expired
        if ($typeKey === 'liquor_inventory' && !$rangeCheck->canSellOnline($businessAccount)) {
            DB::rollBack();

            return response()->json([
                'success' => false,
                'code'    => 'shop_unavailable',
                'message' => 'This shop can\'t take online orders right now. Please choose another shop.',
            ], 422);
        }

        /*
        |--------------------------------------------------------------------------
        | Check Existing Cart Shop
        |--------------------------------------------------------------------------
        |
        | One cart can hold items from several subdivisions (Home Market, Liquor Hub,
        | Cooking Gas, ...), but within a subdivision only ONE shop. Each subdivision
        | is checked out on its own. The stockable type identifies the subdivision.
        | The buyer may replace that subdivision's items instead (replace_cart).
        |
        */

        // Water sells one inventory row as a refill, a new bottle or a truck trip
        // (three stockable types): they are still one subdivision with one shop.
        $subdivisionTypes = $this->subdivisionTypes($typeKey);
        $cartShop = Cart::forCurrent()
            ->whereIn('stockable_type', $subdivisionTypes)
            ->whereNotNull('business_account')
            ->select('business_account')
            ->first();

        if (
            $cartShop &&
            $cartShop->business_account !== $businessAccount &&
            $request->boolean('replace_cart')
        ) {
            // only this subdivision's items; other subdivisions stay in the cart
            $cartIds = Cart::forCurrent()->whereIn('stockable_type', $subdivisionTypes)->pluck('id');

            ItemReservation::whereIn('cart_id', $cartIds)->delete();
            Cart::whereIn('id', $cartIds)->delete();

            $cartShop = null;
        }

        // nothing from this subdivision in the cart yet: after adding, the page reloads so the
        // shop's own products are the ones shown (one shop per subdivision)
        $firstForSubdivision = !$cartShop;

        if ($cartShop && $cartShop->business_account !== $businessAccount) {

            /*
            |--------------------------------------------------------------------------
            | Get Shop Names For Better Message
            |--------------------------------------------------------------------------
            */

            $currentShopName = $this->shopNameFor($cartShop->business_account);

            $newShopName = $this->shopNameFor($businessAccount);

            DB::rollBack();

            return response()->json([
                'success' => false,
                'code' => 'different_shop',
                'message' => 'Your cart already has ' . $this->subdivisionLabel($typeKey) . ' items from another shop.',
                'subdivision' => $this->subdivisionLabel($typeKey),
                'current_shop' => $currentShopName,
                'current_business_account' => $cartShop->business_account,
                'new_shop' => $newShopName,
                'new_business_account' => $businessAccount,
            ], 422);
        }

        /*
        |--------------------------------------------------------------------------
        | Sub Division
        |--------------------------------------------------------------------------
        */

        $subDivisionId = null;

        $code = strtolower(
            str_replace('_', '', $request->subdivision_code)
        );

        $subDivision = DB::table('sub_divisions')
            ->where('db_connection', $code)
            ->first();

        if (!$subDivision) {

            $subDivision = DB::table('sub_divisions')
                ->whereRaw(
                    'LOWER(name) = ?',
                    [str_replace('_', ' ', $request->subdivision_code)]
                )
                ->first();
        }

        $subDivisionId = $subDivision->id ?? null;

        /*
        |--------------------------------------------------------------------------
        | Stock Validation
        |--------------------------------------------------------------------------
        */

        $availableStock = $this->getAvailableStock($product);

        $reserved = ItemReservation::query()
            ->where('stockable_type', $typeKey)
            ->where('stockable_id', $request->stockable_id)
            ->where('expires_at', '>', now())
            ->sum('quantity');

        $available = max(
            0,
            $availableStock - $reserved
        );

        if ($request->quantity > $available) {

            DB::rollBack();

            return response()->json([
                'success' => false,
                'message' => "Only {$available} item(s) available."
            ], 422);
        }

        /*
        |--------------------------------------------------------------------------
        | Existing Cart Item
        |--------------------------------------------------------------------------
        */

        $existing = Cart::forCurrent()
            ->where('stockable_id', $request->stockable_id)
            ->where('stockable_type', $typeKey)
            ->where('business_account', $businessAccount)
            ->first();

        /*
        |--------------------------------------------------------------------------
        | Update Existing Cart
        |--------------------------------------------------------------------------
        */

        if ($existing) {

            $reservedByOthers = ItemReservation::active()
                ->where('stockable_type', $typeKey)
                ->where('stockable_id', $request->stockable_id)
                ->where('cart_id', '!=', $existing->id)
                ->where('expires_at', '>', now())
                ->sum('quantity');

            $availableForThisCart = max(
                0,
                $availableStock - $reservedByOthers
            );

            $newQuantity =
                $existing->quantity + $request->quantity;

            if ($newQuantity > $availableForThisCart) {

                DB::rollBack();

                return response()->json([
                    'success' => false,
                    'message' => "Only {$availableForThisCart} item(s) available."
                ], 422);
            }

            $existing->update([
                'quantity' => $newQuantity
            ]);

            $cart = $existing;

        } else {

            /*
            |--------------------------------------------------------------------------
            | An old (expired) row for the same item
            |--------------------------------------------------------------------------
            | Cart rows older than a day drop out of forCurrent() (scopeActive) but stay
            | in the table, and the unique key (user, session, shop, item) then refused a
            | new row ("Duplicate entry ... cart_user_vendor_product_unique"). Reuse it.
            */

            $stale = Cart::query()
                ->where(function ($q) use ($userId, $sessionId) {
                    if ($userId) {
                        $q->where('user_id', $userId);
                    } else {
                        $q->where('session_id', $sessionId);
                    }
                })
                ->where('stockable_id', $request->stockable_id)
                ->where('stockable_type', $typeKey)
                ->where('business_account', $businessAccount)
                ->lockForUpdate()
                ->first();

            if ($stale) {
                $stale->forceFill([
                    'session_id'       => $sessionId,
                    'subdivision_code' => $request->subdivision_code,
                    'sub_division_id'  => $subDivisionId,
                    'quantity'         => $request->quantity,
                    'shipment_type'    => $request->shipment_type ?? 'quick',
                    'updated_at'       => now(),
                ])->save();

                $cart = $stale;
            }
        }

        if (!isset($cart)) {

            /*
            |--------------------------------------------------------------------------
            | Create Cart Item
            |--------------------------------------------------------------------------
            */

            $cart = Cart::create([
                'user_id'          => $userId,
                'session_id'       => $sessionId,
                'business_account' => $businessAccount,

                'subdivision_code' => $request->subdivision_code,
                'sub_division_id'  => $subDivisionId,

                'stockable_id'     => $request->stockable_id,
                'stockable_type'   => $typeKey,

                'quantity'         => $request->quantity,

                'shipment_type'    => $request->shipment_type ?? 'quick',
            ]);
        }

        /*
        |--------------------------------------------------------------------------
        | Reservation
        |--------------------------------------------------------------------------
        */

        // held for this buyer for a few minutes (config smartmarket.cart_hold_minutes)
        app(CartStock::class)->hold($cart->loadMissing('stockable'));

        DB::commit();

        /*
        |--------------------------------------------------------------------------
        | Cart Count
        |--------------------------------------------------------------------------
        */

        $cartCount = Cart::forCurrent()->sum('quantity');

        return response()->json([
            'success' => true,
            'message' => 'Added to cart!',
            'cart_count' => $cartCount,
            'business_account' => $businessAccount,
            'cart_item_id' => $cart->id,               // item cards switch to "- qty +" (cart.js)
            'item_quantity' => (int) $cart->quantity,
            'expires_at' => now()->addMinutes(CartStock::holdMinutes())->toIso8601String(),
            'reload' => $firstForSubdivision,          // first item from this subdivision: show only its shop
            // ... on that shop's own page (cart.js goes there after the first item from a shop)
            'shop_url' => $firstForSubdivision ? $this->shopUrlFor($code, $businessAccount) : null,
        ]);

    } catch (\Throwable $e) {

        DB::rollBack();

        report($e);

        // no database/SQL text in the toast
        return response()->json([
            'success' => false,
            'message' => 'We could not add this item right now. Please try again.'
        ], 500);
    }
}


    /**
     * Shop name for a business account. Shops live in their subdivision's own
     * database (Home Market, Liquor Hub, ...), so look in each until found.
     */
    /** Subdivision name for a stockable type (config/stockables.php keys). */
    private function subdivisionLabel(string $typeKey): string
    {
        return CartRange::label($typeKey);
    }

    /** Stockable types that make up the same subdivision as $typeKey (one shop per subdivision). */
    private function subdivisionTypes(string $typeKey): array
    {
        return in_array($typeKey, \App\Models\Water\Inventory::TYPES, true)
            ? \App\Models\Water\Inventory::TYPES
            : [$typeKey];
    }

    private function shopNameFor(?string $account): ?string
    {
        if (!$account) {
            return null;
        }

        foreach (['homemarket', 'liquorhub', 'glamroom', 'farmmarket', 'cookinggas', 'water'] as $connection) {
            try {
                $name = DB::connection($connection)
                    ->table('business')
                    ->where('account', $account)
                    ->value('name');

                if ($name) {
                    return $name;
                }
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return null;
    }
}
