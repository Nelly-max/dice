<?php

/*
|--------------------------------------------------------------------------
| Laravel Sanctum: token sign-in for the Smart Market mobile app
|--------------------------------------------------------------------------
| The app signs in with POST /api/v1/auth/login and sends "Authorization: Bearer <token>".
| Tokens live in the customer database (App\Models\Customer\PersonalAccessToken,
| table personal_access_tokens) next to customer_accounts.
|
| 'guard' is empty on purpose: there is no 'web' guard in config/auth.php, and the app
| never uses cookie (SPA) sign-in, so only bearer tokens are accepted.
*/

return [

    // no cookie / SPA sign-in: the website keeps its own session guard ('customer')
    'stateful' => [],

    'guard' => [],

    // minutes; null = each token's own expires_at decides (set at sign-in, see config/mobile.php)
    'expiration' => null,

    // prefix on new tokens so a leaked one is recognisable by secret scanners
    'token_prefix' => env('SANCTUM_TOKEN_PREFIX', 'smk_'),

    'middleware' => [
        'authenticate_session' => Laravel\Sanctum\Http\Middleware\AuthenticateSession::class,
        'encrypt_cookies' => Illuminate\Cookie\Middleware\EncryptCookies::class,
        'validate_csrf_token' => Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class,
    ],

];
