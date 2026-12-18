<?php

namespace App\Services\OrderPayment;

use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

use App\Mail\OrderPlaced;

use App\Models\Customer\CheckoutInvoice;
use App\Models\Customer\CheckoutItem;
use App\Models\Customer\MpesaTransactionOrder;
use App\Models\Customer\Order;
use App\Models\Customer\OrderCustomerDetail;
use App\Models\Customer\OrderBusiness;
use App\Models\Customer\OrderItem;

use App\Services\Notification\SMS\CustomerSMSNotificationService;


class PaymentProcessingService
{
    public function __construct(
    protected CustomerSMSNotificationService $notificationService
    ) {}

    /**
     * Process a successful M-Pesa payment.
     */
    public function processSuccessfulPayment(
        MpesaTransactionOrder $transaction,
        float $amount
    ): void
    {
        $invoice = $transaction->checkoutInvoice;

        if (! $invoice) {
            return;
        }

        /**
         * Increase the amount paid.
         */
        $invoice->increment('amount_paid', $amount);

        $invoice->refresh();

        /**
         * Fully paid.
         */
        if ($invoice->amount_paid >= $invoice->total_amount) {

            $invoice->update([
                'status' => 'order-placed',
            ]);

            $invoice->refresh();

            $this->createOrder($invoice);

            return;
        }

        /**
         * Partial payment.
         * Do not create the order until it is fully paid.
         */
        if ($invoice->amount_paid > 0) {

            $invoice->update([
                'status' => 'partial',
            ]);
        }
    }

    /**
     * The hub has credited the invoice in full (status 'order-placed'): build the order.
     * Safe to call more than once (the order is found and updated, never duplicated,
     * and the customer is told only once).
     */
    public function placePaidOrder(CheckoutInvoice $invoice): ?Order
    {
        $invoice->refresh();

        if ($invoice->status !== 'order-placed' || $invoice->payment_method === 'cash-on-delivery') {
            return null;
        }

        if ((float) $invoice->amount_paid < (float) $invoice->total_amount) {
            Log::warning('Asked to place an order whose invoice is not fully paid.', ['invoice_id' => $invoice->id]);
            return null;
        }

        // the hub's call, the status page and orders:place-paid may arrive together
        return \Illuminate\Support\Facades\Cache::lock('place-order:' . $invoice->id, 60)
            ->block(20, fn () => $this->createOrder($invoice->refresh()));
    }

    /**
     * Process Cash on Delivery.
     */
    public function processCashOnDelivery(
        CheckoutInvoice $invoice
    ): void
    {
        $invoice->update([
            'status' => 'order-placed',
        ]);

        $invoice->refresh();

        $this->createOrder($invoice);
    }

    /**
     * Create or update the order.
     */
    private function createOrder(CheckoutInvoice $invoice): Order
    {
        $isNew = false;   // only a newly placed order is announced (payments can be confirmed twice)

        $order = DB::connection('customer')->transaction(function () use ($invoice, &$isNew) {

            /**
             * Determine the order payment status.
             */
            if ($invoice->payment_method === 'cash-on-delivery') {

                $paymentStatus = 'cod';

            } elseif ($invoice->amount_paid > $invoice->total_amount) {

                $paymentStatus = 'overpaid';

            } elseif ($invoice->amount_paid == $invoice->total_amount) {

                $paymentStatus = 'fully-paid';

            } elseif ($invoice->amount_paid > 0) {

                $paymentStatus = 'partial-payment';

            } else {

                $paymentStatus = 'partial-payment';
            }

            /**
             * Lock existing order if it exists.
             */
            $order = Order::where('checkout_invoice_id', $invoice->id)
                ->lockForUpdate()
                ->first();

            if (! $order) {

                $isNew = true;

                $order = new Order();

                $order->checkout_invoice_id = $invoice->id;

                $order->uuid = (string) Str::ulid();

                $order->order_id = $this->generateOrderId($invoice);

                $order->placed_at = now();
            }

            $order->customer_id     = $invoice->customer_id;
            $order->payment_account = $invoice->payment_account;
            $order->payment_method  = $invoice->payment_method;

            $order->subtotal        = $invoice->subtotal;
            $order->delivery_fee    = $invoice->delivery_fee;
            $order->discount        = $invoice->discount ?? 0;
            $order->total_amount    = $invoice->total_amount;

            $order->payment_status  = $paymentStatus;
            $order->status          = 'placed';
            $order->delivery_note   = $invoice->delivery_note;

            $order->save();

            /*
            |--------------------------------------------------------------------------
            | Store Customer Delivery Details
            |--------------------------------------------------------------------------
            */

            OrderCustomerDetail::updateOrCreate(

                [
                    'order_id' => $order->id,
                ],

                [
                    'customer_id' => $invoice->customer_id,

                    'name' => $invoice->name,

                    'email' => $invoice->email,

                    'phone_number' => $invoice->phone_number,

                    'alternative_phone_number' => $invoice->alternative_phone_number,

                    'delivery_location' => $invoice->delivery_location,

                    'latitude' => $invoice->latitude,

                    'longitude' => $invoice->longitude,
                ]
            );

            /*
            |--------------------------------------------------------------------------
            | Create Order Businesses & Order Items
            |--------------------------------------------------------------------------
            */

            $checkoutItems = CheckoutItem::where(
                'checkout_invoice_id',
                $invoice->id
            )->get();

            $businessGroups = $checkoutItems->groupBy('business_account');

            foreach ($businessGroups as $businessAccount => $items) {

                $firstItem = $items->first();

                $orderBusiness = OrderBusiness::updateOrCreate(

                    [
                        'order_id' => $order->id,
                        'business_account' => $businessAccount,
                    ],

                    [
                        'sub_division_id' => $firstItem->sub_division_id,
                        'status'          => 'pending',
                    ]
                );

                foreach ($items as $item) {

                    $modelClass = config('stockables.' . $item->stockable_type);

                    if (! $modelClass) {
                        throw new \Exception(
                            "Unsupported stockable type: {$item->stockable_type}"
                        );
                    }

                    $stockable = $modelClass::findOrFail($item->stockable_id);

                    $unitPrice = $stockable->checkout_price;

                    $subtotal = $unitPrice * $item->quantity;

                    OrderItem::updateOrCreate(

                        [
                            'order_id' => $order->id,
                            'checkout_item_id' => $item->id,
                        ],

                        [
                            'order_business_id' => $orderBusiness->id,

                            'checkout_item_id' => $item->id,

                            'cart_item_id' => $item->cart_item_id,

                            'stockable_id' => $item->stockable_id,

                            'stockable_type' => $item->stockable_type,

                            'business_account' => $item->business_account,

                            'quantity' => $item->quantity,

                            'unit_price' => $unitPrice,

                            'subtotal' => $subtotal,
                        ]
                    );
                }
            }

            /*
            |--------------------------------------------------------------------------
            | ✨ Cart Cleanup Logic Injected Here
            |--------------------------------------------------------------------------
            */
            $cartItemIds = $checkoutItems->pluck('cart_item_id')->filter()->toArray();

            if (!empty($cartItemIds)) {
                // Using DB query builder to avoid model mass-assignment overhead during batch delete
                DB::connection('customer')
                    ->table('cart')
                    ->whereIn('id', $cartItemIds)
                    ->delete();
            }

            return $order;
        });

        /*
        |--------------------------------------------------------------------------
        | Tell the customer: SMS + email (from info@smartmarket.co.ke)
        |--------------------------------------------------------------------------
        | Once per order, after the response has gone out (an M-Pesa callback must answer
        | quickly), and never failing the order: a failure is only logged.
        */
        if ($isNew) {
            $orderId = $order->id;

            dispatch(static function () use ($orderId) {
                $order = Order::with('customer')->find($orderId);
                if (! $order) {
                    return;
                }

                try {
                    app(CustomerSMSNotificationService::class)->orderPlaced($order);
                } catch (\Throwable $e) {
                    Log::error('Failed to send order placed SMS.', [
                        'order_id' => $order->order_id,
                        'error'    => $e->getMessage(),
                    ]);
                }

                $email = trim((string) $order->customer?->email);
                if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    try {
                        Mail::to($email, $order->customer->name)->send(new OrderPlaced($order));
                    } catch (\Throwable $e) {
                        Log::error('Failed to send order placed email.', [
                            'order_id' => $order->order_id,
                            'error'    => $e->getMessage(),
                        ]);
                    }
                }
            })->afterResponse();
        }

        return $order;
    }

    /**
     * Generate the business order ID.
     *
     * Format:
     * YYYYMMDD + Daily Sequence + County Sequence
     * Example:
     * 20260718000110
     */
    private function generateOrderId(CheckoutInvoice $invoice): string
    {
        $date = now()->format('Ymd');

        /**
         * Lock today's last order.
         */
        $lastOrder = Order::whereDate('created_at', today())
            ->whereNotNull('order_id')
            ->lockForUpdate()
            ->latest('id')
            ->first();

        $dailySequence = 1;

        if ($lastOrder) {

            $dailySequence = ((int) substr($lastOrder->order_id, 8, 4)) + 1;
        }

        return sprintf(
            '%s%04d%02d',
            $date,
            $dailySequence,
            $invoice->county_sequence
        );
    }
}