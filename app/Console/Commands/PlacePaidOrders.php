<?php

namespace App\Console\Commands;

use App\Models\Customer\CheckoutInvoice;
use App\Models\Customer\Order;
use App\Services\OrderPayment\PaymentProcessingService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Safety net: invoices the hub has marked paid in full whose order does not exist yet
 * (the hub could not reach smartmarket). Runs every minute (routes/console.php).
 */
class PlacePaidOrders extends Command
{
    protected $signature = 'orders:place-paid';

    protected $description = 'Place the orders of fully paid invoices that have no order yet';

    public function handle(PaymentProcessingService $payments): int
    {
        $invoices = CheckoutInvoice::where('status', 'order-placed')
            ->where('payment_method', '!=', 'cash-on-delivery')
            ->where('updated_at', '>=', now()->subDays(3))
            ->whereNotIn('id', Order::query()->select('checkout_invoice_id')->whereNotNull('checkout_invoice_id'))
            ->orderBy('id')
            ->limit(50)
            ->get();

        foreach ($invoices as $invoice) {
            try {
                $order = $payments->placePaidOrder($invoice);
                $this->line("Invoice {$invoice->id}: " . ($order ? "order {$order->order_id}" : 'skipped'));
            } catch (\Throwable $e) {
                Log::error('orders:place-paid failed for an invoice', ['invoice_id' => $invoice->id, 'message' => $e->getMessage()]);
                $this->error("Invoice {$invoice->id}: " . $e->getMessage());
            }
        }

        return self::SUCCESS;
    }
}
