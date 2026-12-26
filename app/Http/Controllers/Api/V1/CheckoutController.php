<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Web\Cart\CheckoutController as WebCheckout;
use App\Http\Controllers\Web\Cart\CheckoutControllerV2 as WebInvoice;
use App\Models\Customer\Cart;
use App\Models\Customer\CheckoutInvoice;
use App\Services\Cart\CartStock;
use App\Support\Api\MobileShape;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Checkout for the app, through the website's own checkout code:
 *
 *   POST /checkout/quote     {cart_ids: [..]}  -> totals and the delivery fee for the saved
 *                            delivery location (road distance + the distance bands, or a
 *                            parcel for countrywide shops). Stock is checked and held again.
 *   POST /checkout/invoice   {name, phone, email?, alt_phone?, delivery_note?, payment_method}
 *                            -> the invoice to pay (it uses the quote above, nothing the app
 *                            sends about prices or fees)
 */
class CheckoutController extends ApiController
{
    public function quote(Request $request, CartStock $stock)
    {
        $data = $request->validate([
            'cart_ids' => ['required', 'array', 'min:1', 'max:200'],
            'cart_ids.*' => ['integer'],
        ]);

        $items = Cart::forCurrent()->whereIn('id', $data['cart_ids'])->with(['stockable', 'subdivision.shipment'])->get();
        if ($items->isEmpty()) {
            return $this->fail('These items are no longer in your cart.', 409, 'cart_changed');
        }

        // the shop may have sold out or lowered its stock since: bring the cart in line first
        $sync = $stock->sync($items, true);
        if ($sync['changed']) {
            return $this->fail('Some items in your cart changed because the shop has less in stock. Please check your cart.', 409, 'cart_changed', [
                'removed' => array_values($sync['removed']),
            ]);
        }

        // Liquor Hub: the shop's liquor licence must still be valid
        $liquor = app(\App\Services\LiquorHub\ShopDiscovery::class);
        $blocked = $items
            ->filter(fn ($item) => $item->stockable_type === 'liquor_inventory' && $item->business_account)
            ->pluck('business_account')->unique()
            ->reject(fn ($account) => $liquor->canSellOnline($account));
        if ($blocked->isNotEmpty()) {
            return $this->fail('A Liquor Hub shop in your cart can’t take online orders right now. Remove its items or choose another shop.', 409, 'shop_unavailable');
        }

        // what the website's cart page saves when "Checkout" is pressed
        session(['checkout.shipment' => [[
            'items' => $items->map(fn ($i) => ['cart_id' => (int) $i->id])->values()->all(),
        ]]]);

        $distance = app()->call([app(WebCheckout::class), 'calculateDistance']);
        $quote = $distance instanceof JsonResponse ? $distance->getData(true) : [];

        if ($distance->getStatusCode() >= 400) {
            // out_of_range: the delivery location moved too far from a shop; details.shops says
            // which (subdivision, shop, business_account, radius_km, cart_ids) for the app's choices
            return $this->fail(
                $quote['message'] ?? 'We could not work out the delivery cost.',
                $distance->getStatusCode(),
                $quote['code'] ?? 'quote_failed',
                isset($quote['shops']) ? ['shops' => $quote['shops']] : []
            );
        }

        $subtotal = $items->sum(fn ($i) => ($i->price ?? 0) * $i->quantity);
        $discount = $items->sum(fn ($i) => ($i->stockable->discount ?? 0) * $i->quantity);
        $fee = $quote['fee'] ?? null;
        $location = session('delivery_location');
        $customer = $this->customer();

        return $this->ok([
            'cart_ids' => $items->pluck('id')->map(fn ($id) => (int) $id)->values(),
            'item_count' => (int) $items->sum('quantity'),
            'subtotal' => MobileShape::money($subtotal),
            'discount' => MobileShape::money($discount),
            'delivery_fee' => $fee === null ? null : MobileShape::money($fee),
            'total' => $fee === null ? null : MobileShape::money($subtotal - $discount + $fee),
            'complete' => (bool) ($quote['complete'] ?? false),
            'distance_km' => isset($quote['distance']) ? round((float) $quote['distance'], 1) : null,
            'duration_min' => isset($quote['duration']) ? (int) round((float) $quote['duration']) : null,
            'parcel_eta' => $quote['parcel_eta'] ?? null,
            'stores' => collect($quote['businesses'] ?? [])->map(fn ($b) => [
                'account' => $b['account'], 'name' => $b['name'], 'fee' => MobileShape::money($b['fee']),
                'method' => $b['method'], 'distance_km' => round((float) $b['distance'], 1),
            ])->values(),
            'problems' => collect($quote['problems'] ?? [])->map(fn ($p) => [
                'store' => $p['shop'] ?? null, 'reason' => $p['reason'] ?? 'unknown',
            ])->values(),
            'location' => is_array($location) ? [
                'latitude' => (float) $location['latitude'],
                'longitude' => (float) $location['longitude'],
                'address' => $location['address'] ?? null,
            ] : null,
            'contact' => [
                'name' => $customer->name,
                'email' => $customer->email,
                'phone' => $customer->phone_number,
            ],
            'payment_methods' => [
                ['key' => 'mpesa', 'label' => 'M-Pesa', 'enabled' => true],
            ],
        ]);
    }

    public function invoice(Request $request)
    {
        $request->validate([
            'payment_method' => ['required', 'in:mpesa'],
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'regex:/^(?:\+254|254|0)?[17]\d{8}$/'],
            'email' => ['nullable', 'email', 'max:255'],
            'alt_phone' => ['nullable', 'string', 'max:20'],
            'delivery_note' => ['nullable', 'string', 'max:500'],
        ], [
            'phone.regex' => 'Enter a Kenyan phone number, e.g. 0712 345 678.',
        ]);

        $request->merge(['phone' => str_replace(' ', '', (string) $request->input('phone'))]);

        // the website's invoice step; it reads the quote saved by /checkout/quote
        session()->forget('checkout_invoice_id');
        $response = app()->call([app(WebInvoice::class), 'checkoutInvoice']);
        $invoiceId = session()->pull('checkout_invoice_id');

        if (!$invoiceId) {
            return $this->relay($response);
        }
        session()->forget('_flash');

        $invoice = CheckoutInvoice::where('id', $invoiceId)->where('customer_id', $this->customer()->id)->first();
        if (!$invoice) {
            return $this->fail('We could not create your order. Please try again.', 500, 'invoice_failed');
        }

        return $this->ok(PaymentController::invoiceData($invoice), [], 201);
    }
}
