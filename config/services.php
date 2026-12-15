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

    'dataforseo' => [
        'api_key' => env('DATAFORSEO_API_KEY'),
        'waiting_time' => env('DATAFORSEO_WAITING', 180),
        'base_url' => env('DATAFORSEO_BASE_URL', 'https://api.dataforseo.com'),
    ],

    'cds' => [
        'url' => env('CDSAPI_URL', 'https://cds.climate.copernicus.eu/api'),
        'key' => env('CDSAPI_KEY'),
    ],

    'viator' => [
        'key' => env('VIATOR_API_KEY'),
        'base_url' => env('VIATOR_BASE_URL', 'https://api.viator.com/partner'),
        'search_timeout' => 45,
        'timeout' => 10,
    ],

    'gyg' => [
        'access_token' => env('GYG_ACCESS_TOKEN'),
        'partner_id' => env('GYG_PARTNER_ID'),
        'base_url' => env('GYG_BASE_URL', 'https://api.getyourguide.com/1'),
    ],

    'tours' => [
        'show_images' => (bool) env('TOURS_SHOW_IMAGES', false),
    ],

];
