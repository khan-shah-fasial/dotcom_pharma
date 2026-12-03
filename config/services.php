<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Stripe, Mailgun, SparkPost and others. This file provides a sane
    | default location for this type of information, allowing packages
    | to have a conventional place to find your various credentials.
    |
    */

    'mailgun' => [
        'domain' => env('MAILGUN_DOMAIN'),
        'secret' => env('MAILGUN_SECRET'),
        'endpoint' => env('MAILGUN_ENDPOINT', 'api.mailgun.net'),
    ],

    'ses' => [
        'key' => env('SES_KEY'),
        'secret' => env('SES_SECRET'),
        'region' => env('SES_REGION', 'us-east-1'),
    ],

    'sparkpost' => [
        'secret' => env('SPARKPOST_SECRET'),
    ],

    'stripe' => [
        'model' => App\Models\User::class,
        'key' => env('STRIPE_KEY'),
        'secret' => env('STRIPE_SECRET'),
    ],

    'google' => [
        'client_id'     => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect'      => env('APP_URL').'/social-login/google/callback',
    ],

    'google_contacts' => [
        'client_id' => env('GOOGLE_CONTACTS_CLIENT_ID', 'placeholder-google-contacts-client-id.apps.googleusercontent.com'),
        'client_secret' => env('GOOGLE_CONTACTS_CLIENT_SECRET', 'placeholder-google-contacts-client-secret'),
        'redirect' => env('GOOGLE_CONTACTS_REDIRECT_URI'),
    ],

    'facebook' => [
        'client_id'     => env('FACEBOOK_CLIENT_ID'),
        'client_secret' => env('FACEBOOK_CLIENT_SECRET'),
        'redirect'      => env('APP_URL').'/social-login/facebook/callback',
    ],

    'twitter' => [
        'client_id'     => env('TWITTER_CLIENT_ID'),
        'client_secret' => env('TWITTER_CLIENT_SECRET'),
        'redirect'      => env('APP_URL').'/social-login/twitter/callback',
    ],

    'paytm-wallet' => [
        'env' => env('PAYTM_ENVIRONMENT'),
        'merchant_id' => env('PAYTM_MERCHANT_ID'),
        'merchant_key' => env('PAYTM_MERCHANT_KEY'),
        'merchant_website' => env('PAYTM_MERCHANT_WEBSITE'),
        'channel' => env('PAYTM_CHANNEL'),
        'industry_type' => env('PAYTM_INDUSTRY_TYPE'),
    ],

    'exchangerate' => [
        'key' => env('EXCHANGERATE_API_KEY'),
        'base' => 'https://v6.exchangerate-api.com/v6',
    ],

    'exchangeratesapi' => [
        // .env files have used all three names; the first one set wins.
        'key' => env('EXCHANGERATESAPI_KEY', env('EXCHANGERATE_API_KEY2', env('EXCHANGERATES_API_KEY2'))),
        'base' => env('EXCHANGERATESAPI_BASE_URL', 'https://api.exchangeratesapi.io/v1'),
    ],

    'cron' => [
        'secret' => env('CRON_TOKEN'),
    ],

    'surepass' => [
        'token' => env('SUREPASS_API_TOKEN'),
        // GSTIN, IEC, Aadhaar OTP and passport checks. Sandbox: https://sandbox.surepass.io
        // (a sandbox token only works against the sandbox host).
        'base_url' => env('SUREPASS_BASE_URL', 'https://kyc-api.surepass.io'),
        'digilocker' => [
            'initiate_url' => env('SUREPASS_DIGILOCKER_INITIALIZE_URL', env('SUREPASS_DIGILOCKER_INITIATE_URL')),
            'download_aadhaar_url' => env('SUREPASS_DIGILOCKER_DOWNLOAD_AADHAAR_URL'),
            'callback_url' => env('SUREPASS_DIGILOCKER_CALLBACK_URL'),
        ],
    ],

];
