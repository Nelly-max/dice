<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Web\OrderPayment\MpesaPaymentController;
use App\Http\Controllers\Web\OrderPayment\StatusController;
use App\Models\Customer\CheckoutInvoice;
use App\Models\Customer\Order;
use App\Support\Api\MobileShape;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Paying an invoice with M-Pesa from the app (the website's STK push and status code).
 *
 *   GET  /payments/{invoice}          the invoice (uuid)
 *   POST /payments/{invoice}/mpesa    {phone}: send the M-Pesa prompt to the phone
 *   GET  /payments/{invoice}/status   paid yet? (asks Safaricom when the callback is late);
 *                                     when paid, "order" is the order's uuid
 *
 * Only the customer who made the invoice can see or pay it.
 */
class PaymentController extends ApiController
{
    public function show(string $invoice)
    {
        return $this->ok(self::invoiceData($this->own($invoice)));
    }

    public function mpesa(Request $request, string $invoice)
    {
        $invoice = $this->own($invoice);
        $request->validate([
            'phone' => ['required', 'string', 'max:20'],
        ]);

        if ($invoice->status === 'order-placed' || $invoice->payment_status === 'paid') {
            return $this->fail('This order has already been paid.', 409, 'already_paid');
        }

        // one prompt at a time per invoice, a few per minute at most
        $key = 'api-stk:' . $invoice->id;
        if (RateLimiter::tooManyAttempts($key, 3)) {
            return $this->fail('Please wait ' . RateLimiter::availableIn($key) . ' seconds before sending another M-Pesa prompt.', 429, 'too_many');
        }
        RateLimiter::hit($key, 60);

        $request->merge([
            'invoice_id' => $invoice->id,
            'phone' => preg_replace('/[\s\-().]/', '', (string) $request->input('phone')),
        ]);

        return $this->relay(app()->call([app(MpesaPaymentController::class), 'stkPush']));
    }

    public function status(string $invoice)
    {
        $invoice = $this->own($invoice);

        $response = app()->call([app(StatusController::class), 'status'], ['invoice' => $invoice]);
        $data = $response instanceof JsonResponse ? $response->getData(true) : [];

        $order = !empty($data['paid'])
            ? Order::where('checkout_invoice_id', $invoice->id)->value('uuid')
            : null;
        unset($data['redirect']);

        return $this->ok($data + ['order' => $order]);
    }

    private function own(string $uuid): CheckoutInvoice
    {
        $invoice = CheckoutInvoice::where('uuid', $uuid)->where('customer_id', $this->customer()->id)->first();
        abort_unless($invoice, 404);

        return $invoice;
    }

    public static function invoiceData(CheckoutInvoice $invoice): array
    {
        return [
            'uuid' => (string) $invoice->uuid,
            'number' => $invoice->invoice_number,
            'status' => $invoice->status,
            'payment_method' => $invoice->payment_method,
            'payment_account' => $invoice->payment_account,
            'paybill' => (string) config('mpesa.paybill', '1326358'),
            'subtotal' => MobileShape::money($invoice->subtotal),
            'delivery_fee' => MobileShape::money($invoice->delivery_fee),
            'discount' => MobileShape::money($invoice->discount),
            'total' => MobileShape::money($invoice->total_amount),
            'amount_paid' => MobileShape::money($invoice->amount_paid ?? 0),
            'phone' => $invoice->phone_number,
            'delivery_location' => $invoice->delivery_location,
            'created_at' => MobileShape::date($invoice->created_at),
        ];
    }
}
