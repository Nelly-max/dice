<?php

namespace App\Models\Customer;

use Illuminate\Database\Eloquent\Model;

/** A phone the customer is signed in on in the app, and its Expo push address. */
class CustomerPushToken extends Model
{
    protected $connection = 'customer';

    protected $table = 'customer_push_tokens';

    protected $fillable = ['customer_id', 'personal_access_token_id', 'token', 'platform', 'device', 'last_seen_at'];

    protected $casts = ['last_seen_at' => 'datetime'];
}
