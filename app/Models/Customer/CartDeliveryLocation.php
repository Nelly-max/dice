<?php

namespace App\Models\Customer;

use Illuminate\Database\Eloquent\Model;

/**
 * The delivery location a signed-in customer's cart is for (one row per customer).
 * Kept by App\Services\DeliveryLocationService.
 */
class CartDeliveryLocation extends Model
{
    protected $connection = 'customer';

    protected $table = 'cart_delivery_locations';

    protected $fillable = ['customer_id', 'latitude', 'longitude', 'address', 'county', 'town'];

    protected $casts = [
        'latitude' => 'float',
        'longitude' => 'float',
    ];
}
