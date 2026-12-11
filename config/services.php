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


    'whatsapp' => [
        'url' => env('WHATSAPP_API_URL', 'https://api-whatsapp.prime-code.net'),
        'key' => env('WHATSAPP_API_KEY'),
        // Webhook por instancia (QRCODE_UPDATED, CONNECTION_UPDATE). La API lo envía con el header X-Webhook-Secret.
        // Si la URL queda vacía se usa route('webhooks.whatsapp'), que se arma con APP_URL.
        'webhook_url' => env('WHATSAPP_WEBHOOK_URL'),
        'webhook_secret' => env('WHATSAPP_WEBHOOK_SECRET'),
    ],

    // Clasificación de la cola de entrada del CRM. Solo backend.
    'gemini' => [
        'key' => env('GEMINI_API_KEY'),
        // Alias que apunta al Flash-Lite más reciente; si no existe, se elige uno de la lista de modelos.
        'model' => env('GEMINI_MODEL', 'gemini-flash-lite-latest'),
        'url' => 'https://generativelanguage.googleapis.com/v1beta',
    ],

];
