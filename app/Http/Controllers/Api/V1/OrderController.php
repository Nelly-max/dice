<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Web\Order\OrderController as WebOrders;
use App\Models\Customer\CustomerNotification;
use App\Models\Customer\Order;
use App\Support\Api\MobileShape;
use Illuminate\Http\Request;

/**
 * The customer's orders (the same figures as the Hub's order page) and their notifications.
 *
 *   GET  /orders                 ?page=
 *   GET  /orders/{uuid}          progress, items per shop, payment, delivery
 *   GET  /notifications          ?page=
 *   POST /notifications/read     mark all read
 */
class OrderController extends ApiController
{
    public function index(Request $request)
    {
        $orders = Order::query()
            ->where('customer_id', $this->customer()->id)
            ->latest('placed_at')
            ->latest('id')
            ->simplePaginate(20);

        return $this->ok(collect($orders->items())->map(fn (Order $o) => [
            'uuid' => (string) $o->uuid,
            'number' => $o->order_id,
            'status' => $o->status,
            'payment_status' => $o->payment_status,
            'total' => MobileShape::money($o->total_amount),
            'placed_at' => MobileShape::date($o->placed_at ?? $o->created_at),
        ])->values(), [
            'page' => $orders->currentPage(),
            'has_more' => $orders->hasMorePages(),
        ]);
    }

    public function show(string $uuid)
    {
        $order = Order::where('uuid', $uuid)->where('customer_id', $this->customer()->id)->first();
        if (!$order) {
            return $this->fail('Order not found.', 404, 'not_found');
        }

        $d = app(WebOrders::class)->details($order, withItems: true);
        $invoice = $d['invoice'];
        $payment = $d['payment'];

        return $this->ok([
            'uuid' => (string) $order->uuid,
            'number' => $order->order_id,
            'status' => $order->status,
            'payment_status' => $order->payment_status,
            'payment_method' => $order->payment_method,
            'placed_at' => MobileShape::date($order->placed_at ?? $order->created_at),
            'subtotal' => MobileShape::money($order->subtotal),
            'delivery_fee' => MobileShape::money($order->delivery_fee),
            'discount' => MobileShape::money($order->discount),
            'total' => MobileShape::money($order->total_amount),
            'item_count' => (int) $d['itemCount'],
            'steps' => collect($d['steps'])->map(fn ($at) => MobileShape::date($at))->all(),
            'rider_assigned' => (bool) $d['riderAssigned'],
            'delivery' => [
                'place' => $invoice->delivery_location ?? null,
                'note' => $order->delivery_note ?? $invoice->delivery_note ?? null,
                'name' => $invoice->name ?? null,
                'phone' => $invoice->phone_number ?? null,
            ],
            'payment' => $payment ? [
                'receipt' => $payment->mpesa_receipt,
                'phone' => $payment->phone,
                'amount' => MobileShape::money($payment->amount),
                'at' => MobileShape::date($payment->transaction_date ?? $payment->created_at),
            ] : null,
            'groups' => collect($d['groups'] ?? [])->map(fn ($g) => [
                'store' => $g['shop'],
                'market' => $g['market'],
                'status' => $g['status'],
                'items' => collect($g['items'])->map(fn ($i) => [
                    'name' => $i['name'],
                    'image' => $i['image'],
                    'quantity' => $i['quantity'],
                    'unit_price' => MobileShape::money($i['unit_price']),
                    'subtotal' => MobileShape::money($i['subtotal']),
                ])->values(),
            ])->values(),
        ]);
    }

    public function notifications()
    {
        $page = CustomerNotification::where('customer_id', $this->customer()->id)
            ->latest('id')
            ->simplePaginate(30);

        return $this->ok(collect($page->items())->map(fn ($n) => [
            'id' => (int) $n->id,
            'type' => $n->type,
            'title' => $n->title,
            'body' => $n->body,
            'icon' => $n->icon,      // Font Awesome class, as on the website's bell
            'url' => $n->url,        // where it opens
            'read' => (bool) $n->read_at,
            'at' => MobileShape::date($n->created_at),
        ])->values(), [
            'page' => $page->currentPage(),
            'has_more' => $page->hasMorePages(),
            'unread' => CustomerNotification::where('customer_id', $this->customer()->id)->unread()->count(),
        ]);
    }

    public function readNotifications()
    {
        CustomerNotification::where('customer_id', $this->customer()->id)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        return $this->ok(['read' => true]);
    }
}
