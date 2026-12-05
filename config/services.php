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

    'mailgun' => [
        'domain' => env('MAILGUN_DOMAIN'),
        'secret' => env('MAILGUN_SECRET'),
        'endpoint' => env('MAILGUN_ENDPOINT', 'api.mailgun.net'),
        'scheme' => 'https',
    ],

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    // Beem SMS (booking/order alerts to staff, OTP codes). Keys live in .env only.
    'beem' => [
        'api_key' => env('BEEM_API_KEY'),
        'secret_key' => env('BEEM_SECRET_KEY'),
    ],

    // Store links of the customer app (download page, thank-you SMS after a service)
    'app_links' => [
        'android' => env('APP_ANDROID_URL', 'https://play.google.com/store/apps/details?id=com.dads.garage'),
        'ios' => env('APP_IOS_URL', 'https://apps.apple.com/tz/app/d-world-tanzania/id6499099643'),
        // page with the QR code and both store buttons; the link put in the thank-you SMS
        'download' => env('APP_DOWNLOAD_URL', 'https://apis.dadisonestop.com/app-download'),
    ],
    // thank-you SMS sent by itself when a service is saved
    'thank_you' => [
        'auto' => env('SERVICE_THANK_YOU_AUTO', true),
    ],

    // In-app video calls: optional TURN relay for networks where phones cannot connect directly
    // (comma-separated urls, e.g. "turn:global.relay.metered.ca:80,turn:global.relay.metered.ca:443?transport=tcp")
    'webrtc' => [
        'turn_urls' => env('WEBRTC_TURN_URLS', ''),
        'turn_username' => env('WEBRTC_TURN_USERNAME', ''),
        'turn_credential' => env('WEBRTC_TURN_CREDENTIAL', ''),
    ],

];
