<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    // ==================================
    //     SMS API'S
    // ==================================

    /*
    |--------------------------------------------------------------------------
    | Text SmS
    |--------------------------------------------------------------------------
    */
    'textsms' => [
        'api_key'    => env('TEXTSMS_API_KEY'),
        'partner_id' => env('TEXTSMS_PARTNER_ID'),
        'sender_id'  => env('TEXTSMS_SENDER_ID'),
        'base_url'   => env('TEXTSMS_BASE_URL'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Talk Sasa
    |--------------------------------------------------------------------------
    */
    'talksasa' => [
        'api_key'   => env('TALKSASA_API_KEY'),
        'sender_id' => env('TALKSASA_SENDER_ID'),
        'base_url'  => env('TALKSASA_BASE_URL'),
    ],


    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    //custom    
    'google_maps' => [
        // browser key (Maps JavaScript / Places): restrict it to the site's addresses (HTTP referrers)
        'api_key' => env('GOOGLE_MAPS_API_KEY'),

        // optional Map ID (Google Cloud → Map management, JavaScript, Vector): the rider's delivery
        // map then tilts into a driving view. Without it the map stays flat.
        'map_id' => env('GOOGLE_MAPS_MAP_ID'),

        // server key for road distances at checkout (Routes API, called from PHP). A browser key
        // restricted to HTTP referrers is refused there, so use a key restricted to the server's
        // IP address. Falls back to the browser key.
        'server_key' => env('GOOGLE_MAPS_SERVER_KEY', env('GOOGLE_MAPS_API_KEY')),
    ],

];
