<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Conflicts the hub team raises on an order (customer database).
 *
 * While a conflict is "open" the order is held: the business app's
 * deliveries:complete-expired command will not complete its deliveries,
 * so no money is approved for the business or the rider.
 *
 *   open      raised, order on hold
 *   resolved  settled, the order goes on as normal
 *   refunded  the customer's money was sent back; the order is cancelled
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::connection('customer')->hasTable('order_conflicts')) return;

        Schema::connection('customer')->create('order_conflicts', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('order_id');
            $t->text('reason');
            $t->enum('status', ['open', 'resolved', 'refunded'])->default('open');

            $t->unsignedBigInteger('raised_by')->nullable();
            $t->string('raised_by_name')->nullable();

            $t->text('resolution_note')->nullable();
            $t->unsignedBigInteger('resolved_by')->nullable();
            $t->string('resolved_by_name')->nullable();
            $t->timestamp('resolved_at')->nullable();

            // refund to the customer (paid out by the business app's mpesa:check-disbursements)
            $t->decimal('refund_amount', 12, 2)->nullable();
            $t->string('refund_phone', 20)->nullable();
            $t->unsignedBigInteger('refund_disbursement_id')->nullable();

            $t->timestamps();

            $t->index(['order_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::connection('customer')->dropIfExists('order_conflicts');
    }
};
