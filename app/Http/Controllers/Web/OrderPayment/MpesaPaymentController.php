<?php

namespace App\Http\Controllers\Web\OrderPayment;

use App\Http\Controllers\Controller;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Http;

use App\Models\Customer\CheckoutInvoice;
use App\Models\Customer\MpesaTransactionOrder;

use App\Services\OrderPayment\MpesaService;
use App\Services\OrderPayment\PaymentProcessingService;

class MpesaPaymentController extends Controller
{
    // protected MpesaService $mpesa;

    // public function __construct(MpesaService $mpesa)
    // {
    //     $this->mpesa = $mpesa;
    // }

    public function __construct(
        protected MpesaService $mpesa,
        protected PaymentProcessingService $orderPaymentService
    ) {}


    /**
     * Send the M-Pesa prompt. The hub sends it (it holds the M-Pesa keys and receives every
     * callback: App\Services\OrderPayment\HubPay); the answer is passed back unchanged.
     */
    public function stkPush(Request $request)
    {
        // Strip spaces, dashes, dots and brackets from the phone before validation runs. Any Kenyan
        // mobile number (07… or 01…, e.g. Safaricom's newer 011… and 018… ranges) is accepted;
        // Safaricom itself says whether it can take the prompt.
        if ($request->has('phone')) {
            $request->merge([
                'phone' => preg_replace('/[\s\-().]/', '', (string) $request->phone),
            ]);
        }

        $request->validate([
            'invoice_id' => ['required', 'integer', 'exists:customer.checkout_invoices,id'],
            'phone' => [
                'required',
                'regex:/^(?:\+254|254|0)?(7|1)\d{8}$/'
            ],
        ]);

        $invoice = CheckoutInvoice::findOrFail($request->invoice_id);

        // only the customer who made the invoice
        if (auth('customer')->check() && (int) $invoice->customer_id !== (int) auth('customer')->id()) {
            abort(404);
        }

        if ($invoice->status === 'order-placed') {
            return response()->json([
                'success' => false,
                'message' => 'This invoice has already been paid.',
            ], 422);
        }

        [$status, $body] = app(\App\Services\OrderPayment\HubPay::class)->stk($invoice->id, $request->phone);

        return response()->json($body, $status);
    }

    /**
     * Older prompts only (sent before the hub took over): their callbacks still come here.
     * New prompts call back the hub (/pay/hook/stk on hub.smartmarket.co.ke).
     */
    public function callback(Request $request)
    {
        // the whole callback is kept on the transaction (callback_payload), not in the log
        $payload = $request->all();

        $callback = data_get($payload, 'Body.stkCallback');

        if (! $callback) {
            return response()->json([
                'ResultCode' => 1,
                'ResultDesc' => 'Invalid callback.',
            ]);
        }

        $checkoutRequestId = $callback['CheckoutRequestID'] ?? null;

        if (! $checkoutRequestId) {
            return response()->json(['ResultCode' => 0, 'ResultDesc' => 'Accepted']);
        }

        $transaction = MpesaTransactionOrder::where(
            'checkout_request_id',
            $checkoutRequestId
        )->first();

        if (! $transaction) {

            Log::warning('Transaction not found.', [
                'checkout_request_id' => $checkoutRequestId,
            ]);

            return response()->json([
                'ResultCode' => 0,
                'ResultDesc' => 'Accepted',
            ]);
        }

        /**
         * Settle under a row lock: two copies of the same callback arriving
         * together must not both credit the invoice.
         */
        $outcome = \Illuminate\Support\Facades\DB::connection($transaction->getConnectionName())
            ->transaction(function () use ($transaction, $callback, $payload) {

            $transaction = MpesaTransactionOrder::on($transaction->getConnectionName())
                ->whereKey($transaction->getKey())
                ->lockForUpdate()
                ->first();

            // already settled (success or failure): never settle twice
            if (in_array($transaction->payment_status, ['success', 'failed'], true)) {
                // settled by the status check (STK query), which has no receipt: take the
                // receipt, phone and time from the callback, without crediting again
                if ($transaction->payment_status === 'success' && !$transaction->mpesa_receipt && ($callback['ResultCode'] ?? 1) == 0) {
                    $meta = collect(data_get($callback, 'CallbackMetadata.Item', []));
                    $receipt = optional($meta->firstWhere('Name', 'MpesaReceiptNumber'))['Value'] ?? null;
                    $date = optional($meta->firstWhere('Name', 'TransactionDate'))['Value'] ?? null;

                    $transaction->update(array_filter([
                        'mpesa_receipt' => $receipt,
                        'phone' => optional($meta->firstWhere('Name', 'PhoneNumber'))['Value'] ?? null,
                        'transaction_date' => $date ? Carbon::createFromFormat('YmdHis', (string) $date) : null,
                        'callback_payload' => $payload,
                    ]));

                    Log::info('M-Pesa receipt added to a payment confirmed earlier.', ['transaction_id' => $transaction->id, 'receipt' => $receipt]);
                }

                return 'duplicate';
            }

            $data = [
                'result_code'      => $callback['ResultCode'] ?? null,
                'result_desc'      => $callback['ResultDesc'] ?? null,
                'callback_payload' => $payload,
            ];

            $amount = 0;

            if (($callback['ResultCode'] ?? 1) == 0) {

                $metadata = collect(
                    data_get($callback, 'CallbackMetadata.Item', [])
                );

                $amount = (float) (optional(
                    $metadata->firstWhere('Name', 'Amount')
                )['Value'] ?? 0);

                // must be the amount we asked M-Pesa to collect
                $requested = (float) ($transaction->amount ?? 0);

                if ($requested > 0 && (int) round($amount) !== (int) round($requested)) {
                    Log::critical('M-Pesa callback amount differs from the requested amount; not credited.', [
                        'transaction_id' => $transaction->id,
                        'requested'      => $requested,
                        'reported'       => $amount,
                    ]);

                    $transaction->update($data + ['payment_status' => 'failed']);

                    return 'mismatch';
                }

                $data['payment_status'] = 'success';
                $data['mpesa_receipt'] = optional($metadata->firstWhere('Name', 'MpesaReceiptNumber'))['Value'] ?? null;
                $data['amount'] = $amount;
                $data['phone'] = optional($metadata->firstWhere('Name', 'PhoneNumber'))['Value'] ?? null;

                $transactionDate = optional($metadata->firstWhere('Name', 'TransactionDate'))['Value'] ?? null;

                if ($transactionDate) {
                    $data['transaction_date'] = Carbon::createFromFormat('YmdHis', (string) $transactionDate);
                }

            } else {

                $data['payment_status'] = 'failed';

            }

            $transaction->update($data);

            if ($data['payment_status'] === 'success') {
                $this->orderPaymentService->processSuccessfulPayment($transaction, $amount);
            }

            return $data['payment_status'];
        });

        if ($outcome === 'duplicate') {
            return response()->json(['ResultCode' => 0, 'ResultDesc' => 'Already processed']);
        }

        $transaction->refresh();
        $data = ['payment_status' => $transaction->payment_status, 'mpesa_receipt' => $transaction->mpesa_receipt];

        Log::info('M-Pesa transaction updated.', [
            'transaction_id' => $transaction->id,
            'status' => $data['payment_status'],
            'receipt' => $data['mpesa_receipt'] ?? null,
        ]);

        return response()->json([
            'ResultCode' => 0,
            'ResultDesc' => 'Accepted',
        ]);
    }

}