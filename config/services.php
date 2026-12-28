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

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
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

    // Services that are given a visitor's IP address, one switch each, off by default (App\Support\OutsideLookups).
    // They say where a visitor is and are asked only when the local database has no answer.
    'visitor_lookups' => [
        'freeipapi' => env('SEND_VISITOR_IP_TO_FREEIPAPI', false),
        'ipapico' => env('SEND_VISITOR_IP_TO_IPAPI_CO', false),
        'ipinfo' => env('SEND_VISITOR_IP_TO_IPINFO', false),
        'abstractapi' => env('SEND_VISITOR_IP_TO_ABSTRACTAPI', false),
    ],

    // The country for click statistics and link rules, when Cloudflare is not in front to name it. The file comes from
    // php artisan geolite:update (DB-IP Lite, or MaxMind GeoLite2 with a license key). A path of your own, such as the
    // file LinkHop keeps on the same server, is read and never written.
    'geolite' => [
        'license_key' => env('GEOLITE_LICENSE_KEY'),
        'city_db' => env('GEOLITE_CITY_DB') ?: storage_path('app/GeoLite2-City.mmdb'),
        'asn_db' => env('GEOLITE_ASN_DB') ?: storage_path('app/GeoLite2-ASN.mmdb'),
    ],

    'ipinfo' => [
        'api_key' => env('IPINFO_API_KEY'),
    ],

    'abstractapi' => [
        'api_key' => env('ABSTRACTAPI_KEY'),
    ],

    'turnstile' => [
        'enabled' => (bool) env('TURNSTILE_ENABLED', true),
        'site_key' => env('TURNSTILE_SITE_KEY'),
        'secret' => env('TURNSTILE_SECRET_KEY'),
    ],

    // Purge-by-URL of public bio pages at Cloudflare's edge when a page changes (Hop\Bio\Support\EdgeCache).
    // Both empty: pages still carry their cache headers and leave the edge when their TTL ends.
    'cloudflare' => [
        'zone_id' => env('CLOUDFLARE_ZONE_ID'),
        'api_token' => env('CLOUDFLARE_API_TOKEN'),
    ],

];
