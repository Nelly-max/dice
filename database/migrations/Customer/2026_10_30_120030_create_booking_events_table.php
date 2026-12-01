<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * booking_events (split from 2026_10_30_120029_create_bookings_tables.php, one table per migration).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('customer')->create('booking_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('booking_id')->constrained('bookings')->cascadeOnDelete();
            $t->string('action', 30);                              // requested | confirmed | declined | cancelled | completed | no_show | paid | note | sms
            $t->string('by_type', 20)->nullable();                 // customer | business | hub
            $t->string('by_id', 60)->nullable();
            $t->string('by_name')->nullable();
            $t->text('note')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::connection('customer')->dropIfExists('booking_events');
    }
};
