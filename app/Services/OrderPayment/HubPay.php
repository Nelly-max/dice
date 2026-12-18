<?php

namespace App\Services\OrderPayment;

use App\Support\InternalSignature;
use Illuminate\Support\Facades\Log;

/** smartmarket -> hub: the hub sends and checks M-Pesa prompts (signed calls). */
class HubPay
{
    /**
     * Send the STK prompt for an invoice. Returns [http status, json body] as the hub
     * answered (success, message, data: Safaricom's answer).
     */
    public function stk(int $invoiceId, string $phone): array
    {
        try {
            $r = InternalSignature::post(config('hub.url') . '/internal/pay/stk', ['invoice_id' => $invoiceId, 'phone' => $phone], 40);
        } catch (\Throwable $e) {
            Log::error('Hub unreachable for an STK prompt', ['invoice_id' => $invoiceId, 'message' => $e->getMessage()]);
            return [503, ['success' => false, 'message' => 'Payments are unavailable right now. Try again in a moment.']];
        }

        $body = $r->json();
        if (!is_array($body)) {
            Log::error('Hub gave an unexpected answer for an STK prompt', ['invoice_id' => $invoiceId, 'status' => $r->status(), 'body' => mb_substr($r->body(), 0, 300)]);
            return [502, ['success' => false, 'message' => 'Unable to initiate payment.']];
        }

        // every prompt leaves a line: what the hub answered (so "nothing happened" can be traced)
        Log::log($r->successful() && !empty($body['success']) ? 'info' : 'warning', 'STK prompt via the hub', [
            'invoice_id' => $invoiceId,
            'hub_status' => $r->status(),
            'success' => (bool) ($body['success'] ?? false),
            'message' => $body['message'] ?? null,
            'checkout_request_id' => $body['data']['CheckoutRequestID'] ?? null,
        ]);

        return [$r->status(), $body];
    }

    /** A pending prompt without a callback yet: the hub asks Safaricom and settles it. */
    public function check(int $transactionId): void
    {
        try {
            InternalSignature::post(config('hub.url') . '/internal/pay/stk/check', ['transaction_id' => $transactionId], 20);
        } catch (\Throwable $e) {
            Log::warning('Hub unreachable for an STK check', ['transaction_id' => $transactionId, 'message' => $e->getMessage()]);
        }
    }
}
