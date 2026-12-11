<?php

namespace App\Models\Customer;

use Laravel\Sanctum\PersonalAccessToken as SanctumToken;

/**
 * Mobile app sign-in tokens, in the customer database (registered in AppServiceProvider).
 */
class PersonalAccessToken extends SanctumToken
{
    protected $connection = 'customer';

    protected $table = 'personal_access_tokens';
}
