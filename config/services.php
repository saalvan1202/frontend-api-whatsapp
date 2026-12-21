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

    // Notificaciones push (Web Push / VAPID) al celular y la computadora. Claves: php artisan push:claves.
    'webpush' => [
        'public_key' => env('VAPID_PUBLIC_KEY'),
        'private_key' => env('VAPID_PRIVATE_KEY'),
        'subject' => env('VAPID_SUBJECT', 'mailto:soporte@prime-code.net'),
    ],

    // Clasificación de la cola de entrada del CRM. Solo backend.
    'gemini' => [
        'key' => env('GEMINI_API_KEY'),
        // Alias que apunta al Flash-Lite más reciente; si no existe, se elige uno de la lista de modelos.
        'model' => env('GEMINI_MODEL', 'gemini-flash-lite-latest'),
        'url' => 'https://generativelanguage.googleapis.com/v1beta',
    ],

    // Integración con Google (Calendar + Meet) por OAuth. Solo backend.
    // Redirect URI autorizada en Google Cloud: {APP_URL}/integraciones/google/callback (o GOOGLE_REDIRECT_URI).
    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URI'),
    ],

    // Instagram (mensajes directos) con "Instagram API with Instagram Login" de Meta. Solo backend.
    // Redirect URI en la app de Meta: {APP_URL}/integraciones/instagram/callback (o INSTAGRAM_REDIRECT_URI).
    // Webhook: {APP_URL}/api/webhooks/instagram con INSTAGRAM_WEBHOOK_VERIFY_TOKEN; firma con el secreto de la app.
    'instagram' => [
        'client_id' => env('INSTAGRAM_APP_ID'),
        'client_secret' => env('INSTAGRAM_APP_SECRET'),
        // Configuración de "Unified login" (apps nuevas de Meta). Vacío = inicio de sesión de Instagram (apps antiguas).
        'config_id' => env('INSTAGRAM_CONFIG_ID'),
        'redirect' => env('INSTAGRAM_REDIRECT_URI'),
        'verify_token' => env('INSTAGRAM_WEBHOOK_VERIFY_TOKEN'),
        'version' => env('INSTAGRAM_GRAPH_VERSION', 'v27.0'),
    ],

];
