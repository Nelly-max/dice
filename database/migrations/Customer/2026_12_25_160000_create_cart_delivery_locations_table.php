<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The delivery location the signed-in customer's cart is for.
 *
 * The cart already follows the account (cart.user_id); its delivery location now does too, so
 * signing in on another phone or browser carries on with the same pin and the same shops, and
 * checkout always has a location. One row per customer (App\Models\Customer\CartDeliveryLocation,
 * kept by App\Services\DeliveryLocationService). Guests keep theirs in the session as before.
 *
 * Run with: php artisan migrate:all  (this folder runs on 'customer').
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::connection('customer')->hasTable('cart_delivery_locations')) {
            return;
        }

        Schema::connection('customer')->create('cart_delivery_locations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('customer_id')->unique();
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->string('address', 255)->nullable();   // what the customer sees for the pin
            $table->string('county', 120)->nullable();    // parcel zones (countrywide delivery)
            $table->string('town', 120)->nullable();
            $table->timestamps();

            $table->foreign('customer_id')->references('id')->on('customer_accounts')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::connection('customer')->dropIfExists('cart_delivery_locations');
    }
};
