<?php

/*
|--------------------------------------------------------------------------
| Smart Market mobile app (iOS / Android)
|--------------------------------------------------------------------------
| Read by GET /api/v1/meta when the app starts. Change these in .env without a new app build:
| force an update, show a maintenance notice, or point people to the stores.
*/

return [

    // app versions (x.y.z): below min_version the app asks the person to update before going on
    'min_version' => env('MOBILE_MIN_VERSION', '1.0.0'),
    'latest_version' => env('MOBILE_LATEST_VERSION', '1.0.0'),

    'store_urls' => [
        'ios' => env('MOBILE_IOS_URL', ''),
        'android' => env('MOBILE_ANDROID_URL', ''),
    ],

    // true: the app shows the message below instead of shopping (orders already placed are unaffected)
    'maintenance' => (bool) env('MOBILE_MAINTENANCE', false),
    'maintenance_message' => env('MOBILE_MAINTENANCE_MESSAGE', 'Smart Market is being updated. Please try again in a few minutes.'),

    // how long a sign-in lasts on a phone (days); the app renews it while it is being used
    'token_days' => (int) env('MOBILE_TOKEN_DAYS', 60),

    // requests per minute per signed-in person (or per phone when signed out)
    'rate_per_minute' => (int) env('MOBILE_RATE_PER_MINUTE', 180),

    'support' => [
        'email' => env('MOBILE_SUPPORT_EMAIL', 'info@smartmarket.co.ke'),
        'phone' => env('MOBILE_SUPPORT_PHONE', ''),
        'whatsapp' => env('MOBILE_SUPPORT_WHATSAPP', ''),
    ],

    // pages opened from the app (terms and privacy policy are required by the app stores)
    'links' => [
        'terms' => env('MOBILE_TERMS_URL', rtrim((string) env('APP_URL', ''), '/') . '/terms'),
        'privacy' => env('MOBILE_PRIVACY_URL', rtrim((string) env('APP_URL', ''), '/') . '/privacy-policy'),
        'help' => env('MOBILE_HELP_URL', rtrim((string) env('APP_URL', ''), '/') . '/help'),
    ],

];
