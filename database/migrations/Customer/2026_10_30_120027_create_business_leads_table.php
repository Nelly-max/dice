<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * business_leads (split from 2026_10_30_120028_create_business_leads_tables.php, one table per migration).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('customer')->create('business_leads', function (Blueprint $table) {
            $table->id();
            $table->string('name');                                   // business name
            $table->string('contact_name')->nullable();               // person to talk to
            $table->string('phone', 20);
            $table->string('phone_2', 20)->nullable();
            $table->string('email')->nullable();
            $table->unsignedBigInteger('sub_division_id')->nullable(); // market it would join (hub.sub_divisions)
            $table->string('business_type')->nullable();               // e.g. shop, supermarket, salon
            $table->unsignedBigInteger('county_id')->nullable();
            $table->unsignedBigInteger('town_id')->nullable();
            $table->unsignedBigInteger('place_id')->nullable();
            $table->string('address')->nullable();                     // street / building / landmark
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->string('status', 30)->default('new');
            $table->string('source')->nullable();                      // walk-in, referral, phone, ...
            $table->text('notes')->nullable();
            $table->unsignedInteger('messages_sent')->default(0);
            $table->timestamp('last_contacted_at')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();      // hub user
            $table->unsignedBigInteger('marketer_id')->nullable();
            $table->timestamps();

            $table->index('phone');
            $table->index('status');
            $table->index('sub_division_id');
            $table->index('marketer_id');
            $table->index(['county_id', 'town_id']);
        });
    }

    public function down(): void
    {
        Schema::connection('customer')->dropIfExists('business_leads');
    }
};
