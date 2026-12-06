<?php

namespace App\Http\Controllers\Web\Order;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

use App\Models\Customer\Order;
use App\Models\Customer\CheckoutInvoice;
use App\Models\Customer\Delivery;
use App\Models\Customer\MpesaTransactionOrder;
use App\Models\Customer\OrderBusiness;
use App\Models\Customer\OrderItem;

class OrderController extends Controller
{

    /**
     * "Order placed" page (after payment): progress, what was paid and where it goes.
     * Only the customer who placed the order can open it.
     */
    public function orderPlaced(Order $order)
    {
        $customer = $this->owner($order);

        // exact case: the folder is Orders (Linux servers), and the 'Orders.*' view composer shares $shopping
        return view('Orders.success', $this->details($order) + ['customer' => $customer]);
    }

    /**
     * One order in the Hub (Hub → Orders → an order): progress, items per shop, payment, delivery.
     */
    public function show(Order $order)
    {
        $customer = $this->owner($order);

        return view('Hub.order', $this->details($order, withItems: true) + ['customer' => $customer]);
    }

    /** the logged-in customer, who must be the one who placed the order (404 otherwise) */
    private function owner(Order $order)
    {
        $customer = Auth::guard('customer')->user();
        abort_unless($customer && (int) $order->customer_id === (int) $customer->id, 404);

        return $customer;
    }

    /**
     * What both order pages show.
     * steps: when each step happened (null = not yet): confirmed, ready (a shop accepted),
     * rider (picked up / dispatched), delivered.
     * groups (withItems): per shop: name, status, items [name, image, quantity, unit_price, subtotal].
     * Also used by the "order placed" email (App\Mail\OrderPlaced).
     */
    public function details(Order $order, bool $withItems = false): array
    {
        $order->loadMissing('checkoutInvoice');

        $items = OrderItem::where('order_id', $order->id)->orderBy('id')->get();
        $shops = OrderBusiness::where('order_id', $order->id)->orderBy('id')->get();
        // a delivery belongs to one shop's part of the order (deliveries.order_id = order_businesses.id)
        $deliveries = $shops->isEmpty() ? collect() : Delivery::whereIn('order_id', $shops->pluck('id'))
            ->get(['order_id', 'rider_account', 'assigned_at', 'picked_up_at', 'delivered_at']);

        $payment = $order->checkout_invoice_id
            ? MpesaTransactionOrder::where('checkout_invoice_id', $order->checkout_invoice_id)
                ->where('payment_status', 'success')
                ->latest('id')
                ->first(['mpesa_receipt', 'phone', 'amount', 'transaction_date', 'created_at'])
            : null;

        // progress from the timestamps (earliest shop / delivery that got there)
        $first = fn ($rows, string $col) => $rows->pluck($col)->filter()->sort()->first();
        $steps = [
            'confirmed' => $order->placed_at ?? $order->created_at,
            'ready' => $first($shops, 'accepted_at'),
            'rider' => $first($deliveries, 'picked_up_at') ?? $first($shops, 'dispatched_at'),
            'delivered' => $order->completed_at ?? $first($deliveries, 'delivered_at') ?? $first($shops, 'delivered_at'),
        ];

        $data = [
            'order' => $order,
            'invoice' => $order->checkoutInvoice,
            'itemCount' => (int) $items->sum('quantity'),
            'shopCount' => max(1, $shops->count()),
            'payment' => $payment,
            'steps' => $steps,
            'riderAssigned' => (bool) $first($deliveries, 'assigned_at'),
        ];

        if ($withItems) {
            $data['groups'] = $this->itemGroups($items, $shops, $deliveries);
        }

        return $data;
    }

    /** the order's items, grouped per shop, with names and pictures from each shop's inventory */
    private function itemGroups($items, $shops, $deliveries): array
    {
        // sub-division id -> [name, database connection] (hub.sub_divisions)
        $subs = $shops->pluck('sub_division_id')->filter()->unique()->isEmpty() ? collect()
            : DB::connection('hub')->table('sub_divisions')->whereIn('id', $shops->pluck('sub_division_id')->filter()->unique())
                ->get(['id', 'name', 'db_connection'])->keyBy('id');

        $shopName = function ($shop) use ($subs) {
            $conn = $subs[$shop->sub_division_id]->db_connection ?? null;
            if (!$conn || !config("database.connections.$conn")) {
                return null;
            }
            try {
                return DB::connection($conn)->table('business')->where('account', $shop->business_account)->value('name');
            } catch (\Throwable $e) {
                return null;
            }
        };

        $line = function (OrderItem $it) {
            $name = null; $image = null;
            try {
                $stock = $it->stockable;   // lives in the shop's own database (config/stockables.php)
                if ($stock) {
                    $name = method_exists($stock, 'getCartDisplayName') ? $stock->getCartDisplayName() : ($stock->name ?? null);
                    $image = method_exists($stock, 'getCartImage') ? $stock->getCartImage() : null;
                }
            } catch (\Throwable $e) {
                // shop database unreachable or item removed: keep the line with its code
            }

            return [
                'name' => $name ?: ($it->item_code ? 'Item ' . $it->item_code : 'Item'),
                'image' => $image,
                'quantity' => (int) $it->quantity,
                'unit_price' => (float) $it->unit_price,
                'subtotal' => (float) ($it->subtotal ?? $it->unit_price * $it->quantity),
            ];
        };

        $groups = [];
        foreach ($shops as $shop) {
            $lines = $items->where('order_business_id', $shop->id);
            if ($lines->isEmpty()) {
                $lines = $items->where('business_account', $shop->business_account)->whereNull('order_business_id');
            }
            $delivery = $deliveries->where('order_id', $shop->id)->sortByDesc('assigned_at')->first();

            $groups[] = [
                'shop' => $shopName($shop) ?: 'Shop',
                'market' => $subs[$shop->sub_division_id]->name ?? null,
                'status' => $delivery?->delivered_at || $shop->delivered_at ? 'Delivered'
                    : ($delivery?->picked_up_at || $shop->dispatched_at ? 'On the way'
                    : ($shop->accepted_at ? 'Getting ready' : 'Waiting for the shop')),
                'items' => $lines->map($line)->values()->all(),
            ];
        }

        // items not tied to a shop row (older orders)
        $loose = $items->reject(fn ($it) => $shops->contains(fn ($s) => (int) $it->order_business_id === (int) $s->id
            || ($it->order_business_id === null && $it->business_account === $s->business_account)));
        if ($loose->isNotEmpty()) {
            $groups[] = ['shop' => 'Items', 'market' => null, 'status' => null, 'items' => $loose->map($line)->values()->all()];
        }

        return $groups;
    }

    /**
     * List customer's orders.
     */
    public function index(Request $request)
    {
        $customer = Auth::guard('customer')->user();

        $search = trim((string) $request->query('search', ''));

        // rows per page: 10, 15, 25 or 50 (default 15)
        $perPage = (int) $request->query('per_page', 15);
        if (!in_array($perPage, [10, 15, 25, 50], true)) {
            $perPage = 15;
        }

        $orders = Order::with('checkoutInvoice')
            ->where('customer_id', $customer->id)
            ->when($search !== '', function ($query) use ($search) {
                $like = '%' . addcslashes($search, '%_\\') . '%';

                $query->where(function ($q) use ($like) {
                    $q->where('order_id', 'like', $like)
                        ->orWhere('status', 'like', $like)
                        ->orWhere('payment_status', 'like', $like)
                        ->orWhere('delivery_note', 'like', $like)
                        ->orWhereHas('checkoutInvoice', fn ($i) => $i->where('invoice_number', 'like', $like));
                });
            })
            ->latest('placed_at')
            ->paginate($perPage)
            ->withQueryString();

        return view('Hub.orders', compact('orders', 'search', 'perPage'));
    }

}