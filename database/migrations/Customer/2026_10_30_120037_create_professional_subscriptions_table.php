<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * professional_subscriptions (split from 2026_10_30_120030_create_professionals_tables.php, one table per migration).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('customer')->create('professional_subscriptions', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('professional_id')->index();
            $t->unsignedBigInteger('tariff_id');
            $t->decimal('amount', 12, 2);
            $t->string('status', 20)->default('pending');              // pending | active | expired | cancelled
            $t->timestamp('starts_at')->nullable();
            $t->timestamp('ends_at')->nullable();
            $t->string('payment_reference', 60)->nullable();
            $t->string('activated_by')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::connection('customer')->dropIfExists('professional_subscriptions');
    }
};
