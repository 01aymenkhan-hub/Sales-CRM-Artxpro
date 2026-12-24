<?php

return [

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
        // Future-ready toggle for eligible Google Workspace accounts (disabled by default for standard free Gmail accounts)
        'workspace_artifacts_enabled' => filter_var(env('GOOGLE_WORKSPACE_ARTIFACTS_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
        // Modular Drive / Artifact scopes reserved for future Google Workspace activation (NOT requested on free Gmail accounts)
        'future_workspace_drive_scopes' => [
            'https://www.googleapis.com/auth/drive.readonly',
        ],
    ],

    'google_maps' => [
        'api_key' => env('GOOGLE_MAPS_API_KEY'),
    ],

    'slack' => [
        'webhook_url' => env('SLACK_WEBHOOK_URL'),
        'bot_token' => env('SLACK_BOT_TOKEN'),
        'channel_id' => env('SLACK_CHANNEL_ID'),
        'channel_name' => env('SLACK_CHANNEL_NAME', '#sales-day-shift'),
    ],

    'whatsapp' => [
        'mode' => env('WHATSAPP_MODE', 'sandbox'), // 'sandbox' or 'official'
        'api_version' => env('WHATSAPP_API_VERSION', 'v21.0'),
        'verify_token' => env('WHATSAPP_VERIFY_TOKEN', 'salescrm_artxpro_wa_verify'),
        'app_secret' => env('WHATSAPP_APP_SECRET'),
    ],

    'meta_ads' => [
        'verify_token' => env('META_ADS_VERIFY_TOKEN', 'salescrm_artxpro_meta_verify'),
        'app_secret' => env('META_ADS_APP_SECRET'),
        'page_access_token' => env('META_ADS_PAGE_ACCESS_TOKEN'),
    ],

    'google_ads' => [
        'webhook_key' => env('GOOGLE_ADS_WEBHOOK_KEY'),
    ],

    'webpush' => [
        'subject' => env('VAPID_SUBJECT') ?: (env('APP_URL') ?: env('RENDER_EXTERNAL_URL', 'mailto:head@artxpro.com')),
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
