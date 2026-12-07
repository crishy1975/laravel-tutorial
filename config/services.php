<?php
// Pfad: config/services.php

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


    'anthropic' => [
        'api_key' => env('ANTHROPIC_API_KEY'),
        // Leer lassen = neuestes Modell der Familie automatisch wählen
        'model'          => env('ANTHROPIC_MODEL'),
        'model_family'   => env('ANTHROPIC_MODEL_FAMILY', 'sonnet'),
        // Nur wenn die Modellliste nicht erreichbar ist
        'fallback_model' => env('ANTHROPIC_FALLBACK_MODEL', 'claude-sonnet-5-5'),
    ],



];
