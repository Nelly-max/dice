<?php

namespace App\Http\Controllers\Internal;

use App\Http\Controllers\Controller;
use App\Models\Customer\CheckoutInvoice;
use App\Services\OrderPayment\PaymentProcessingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * hub -> smartmarket (signed, App\Http\Middleware\VerifyHubSignature):
 *   POST /internal/orders/place {invoice_id}
 * The hub has credited the invoice in full; build the order and tell the customer.
 */
class OrderPlacementController extends Controller
{
    public function place(Request $request, PaymentProcessingService $payments): JsonResponse
    {
        $data = $request->validate(['invoice_id' => ['required', 'integer', 'min:1']]);

        $invoice = CheckoutInvoice::find($data['invoice_id']);
        if (!$invoice) {
            return response()->json(['success' => false, 'message' => 'Invoice not found.'], 404);
        }

        try {
            $order = $payments->placePaidOrder($invoice);
        } catch (\Throwable $e) {
            Log::error('Placing a paid order failed', ['invoice_id' => $invoice->id, 'message' => $e->getMessage()]);
            return response()->json(['success' => false, 'message' => 'Not placed yet.'], 500);
        }

        return response()->json(['success' => (bool) $order, 'order_id' => $order?->order_id]);
    }
}
