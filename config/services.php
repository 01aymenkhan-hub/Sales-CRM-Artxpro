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

    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect_uri' => env('GOOGLE_REDIRECT_URI') ?: rtrim((string) (env('APP_URL') ?: env('RENDER_EXTERNAL_URL', 'http://localhost:8000')), '/') . '/integrations/google/callback',
    ],

    'zoom' => [
        'account_id' => env('ZOOM_ACCOUNT_ID'),
        'client_id' => env('ZOOM_CLIENT_ID'),
        'client_secret' => env('ZOOM_CLIENT_SECRET'),
    ],

    'clickup' => [
        'client_id' => env('CLICKUP_CLIENT_ID'),
        'client_secret' => env('CLICKUP_CLIENT_SECRET'),
        'redirect_uri' => env('CLICKUP_REDIRECT_URI') ?: rtrim((string) (env('APP_URL') ?: env('RENDER_EXTERNAL_URL', 'http://localhost:8000')), '/') . '/integrations/clickup/callback',
        'api_base_url' => env('CLICKUP_API_BASE_URL', 'https://api.clickup.com/api/v2'),
        'oauth_authorize_url' => env('CLICKUP_OAUTH_AUTHORIZE_URL', 'https://app.clickup.com/api'),
        'webhook_secret' => env('CLICKUP_WEBHOOK_SECRET'),
    ],

    'webpush' => [
        'subject' => env('VAPID_SUBJECT') ?: (env('APP_URL') ?: env('RENDER_EXTERNAL_URL', 'mailto:admin@crm.test')),
        'public_key' => env('VAPID_PUBLIC_KEY'),
        'private_key' => env('VAPID_PRIVATE_KEY'),
    ],

    'expo_push' => [
        'endpoint' => env('EXPO_PUSH_ENDPOINT', 'https://exp.host/--/api/v2/push/send'),
        'access_token' => env('EXPO_PUSH_ACCESS_TOKEN'),
        'channel_id' => env('EXPO_PUSH_ANDROID_CHANNEL', 'crm-alerts'),
        'timeout' => (int) env('EXPO_PUSH_TIMEOUT', 15),
    ],

];
