<?php

namespace App\Http\Controllers\Web\OrderPayment;

use App\Http\Controllers\Controller;

use App\Models\Customer\Order;
use App\Models\Customer\CheckoutInvoice;
use App\Models\Customer\MpesaTransactionOrder;
use App\Services\OrderPayment\PaymentProcessingService;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Polled by resources/js/orderPayment.js every few seconds while the customer
 * is on the M-Pesa page. Read only: it reports what the M-Pesa callbacks have
 * already saved, so the page can show each step (prompt sent, waiting for PIN,
 * cancelled, part paid, paid).
 *
 * If the M-Pesa callback has not arrived for a pending STK prompt, it asks the hub
 * to check with Safaricom (STK Push Query); the hub settles it exactly as the
 * callback would, and never twice.
 */
class StatusController extends Controller
{
    public function __construct(
        protected PaymentProcessingService $orderPaymentService
    ) {}

    public function status(CheckoutInvoice $invoice)
    {
        // only the customer who made the invoice
        abort_unless((int) $invoice->customer_id === (int) auth('customer')->id(), 404);

        $this->checkPendingPrompt($invoice);
        $invoice->refresh();

        $total = (float) $invoice->total_amount;
        $paid = (float) ($invoice->amount_paid ?? 0);

        $response = [
            'paid' => false,
            'status' => $invoice->status,
            'total' => $total,
            'amount_paid' => $paid,
            'balance' => max(0, $total - $paid),
            'stk' => null,
        ];

        if ($invoice->status === 'order-placed') {

            $order = Order::where(
                'checkout_invoice_id',
                $invoice->id
            )->first();

            $response['paid'] = true;
            $response['redirect'] = $order ? route('orders.placed', $order) : null;
        }

        // the latest STK prompt for this invoice (its callback fills result_code / result_desc)
        $stk = MpesaTransactionOrder::where('checkout_invoice_id', $invoice->id)
            ->where('payment_method', 'stk_push')
            ->latest('id')
            ->first();

        if ($stk) {
            $response['stk'] = [
                'checkout_request_id' => $stk->checkout_request_id,
                'state' => $stk->payment_status,          // pending | success | failed
                'code' => $stk->result_code,
                'message' => $stk->result_desc,
                'receipt' => $stk->mpesa_receipt,
            ];
        }

        return response()->json($response);
    }

    /**
     * Pending STK prompt without a callback yet: the hub asks Safaricom and settles it.
     * Then, if the invoice is paid but its order is missing (the hub could not reach us),
     * place it here.
     */
    private function checkPendingPrompt(CheckoutInvoice $invoice): void
    {
        $stk = MpesaTransactionOrder::where('checkout_invoice_id', $invoice->id)
            ->where('payment_method', 'stk_push')
            ->latest('id')
            ->first();

        // pending, or "failed" without a callback (the query can say failed while the customer
        // is still entering the PIN): the hub asks Safaricom again and credits it if paid
        $recheck = $stk
            && $stk->payment_status === 'failed'
            && empty($stk->callback_payload)
            && $stk->created_at?->gt(now()->subHour());

        if (
            $stk
            && ($stk->payment_status === 'pending' || $recheck)
            && $stk->checkout_request_id
            && ! $stk->created_at?->gt(now()->subSeconds(8))
            && Cache::add('mpesa-stk-query:' . $stk->id, 1, $recheck ? 15 : 5)
        ) {
            app(\App\Services\OrderPayment\HubPay::class)->check($stk->id);
            $invoice->refresh();
        }

        if ($invoice->status === 'order-placed' && ! Order::where('checkout_invoice_id', $invoice->id)->exists()) {
            try {
                $this->orderPaymentService->placePaidOrder($invoice);
            } catch (\Throwable $e) {
                Log::error('Could not place a paid order', ['invoice_id' => $invoice->id, 'message' => $e->getMessage()]);
            }
        }
    }
}
