<?php

namespace App\Models\Customer;

use Laravel\Sanctum\HasApiTokens;

/**
 * A customer signed in on the mobile app. Same table and rules as CustomerAccount; only the
 * API uses this class, so the website keeps working even before Sanctum is installed.
 */
class ApiCustomer extends CustomerAccount
{
    use HasApiTokens;

    /** tokens point at this class (personal_access_tokens.tokenable_type) */
    public function getMorphClass()
    {
        return self::class;
    }
}
