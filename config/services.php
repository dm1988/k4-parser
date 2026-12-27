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
    'airport_provider' => [
        'url' => env('AIRPORT_PROVIDER_URL', 'http://localhost/api/v1'),
    ],

    'flightaware' => [
        'url' => env('FLIGHTAWARE_URL', 'https://www.flightaware.com/live/flight'),
    ],

    'flightradar24' => [
        'url' => env('FLIGHTRADAR24_URL', 'https://www.flightradar24.com/data'),
    ],

    'buy_me_a_coffee' => [
        'url' => env('BUY_ME_A_COFFEE_URL', 'https://buymeacoffee.com/crewcompass'),
        'prompt_after_extractions' => (int) env('BUY_ME_A_COFFEE_PROMPT_AFTER_EXTRACTIONS', 7),
        'prompt_interval' => (int) env('BUY_ME_A_COFFEE_PROMPT_INTERVAL', 2),
    ],

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'mailgun' => [
        'domain' => env('MAILGUN_DOMAIN'),
        'secret' => env('MAILGUN_SECRET'),
        'endpoint' => env('MAILGUN_ENDPOINT', 'api.mailgun.net'),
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

    'ocr' => [
        'tesseract_path' => env('TESSERACT_PATH', '/usr/bin/tesseract'),
        'pdftoppm_path' => env('PDFTOPPM_PATH', '/usr/bin/pdftoppm'),
        'max_processes' => (int) env('OCR_MAX_PROCESSES', 2),
        'resolution_dpi' => (int) env('OCR_RESOLUTION_DPI', 200),
    ],

];
