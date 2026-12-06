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

    'fivem' => [
        'ip' => env('FIVEM_SERVER_IP'),
        'port' => env('FIVEM_SERVER_PORT', '30120'),
        'duty_history_url' => env('FIVEM_DUTY_HISTORY_URL'),
        'duty_history_key' => env('FIVEM_DUTY_HISTORY_KEY', env('API_KEY')),
        'duty_history_auth' => env('FIVEM_DUTY_HISTORY_AUTH', 'api_key'),
        'duty_history_job' => env('FIVEM_DUTY_HISTORY_JOB'),
        'duty_history_timeout' => (int) env('FIVEM_DUTY_HISTORY_TIMEOUT', 30),
    ],

    'discord' => [
        'bot_token' => env('DISCORD_BOT_TOKEN'),
        'duty_channel_id' => env('DISCORD_DUTY_CHANNEL_ID'),
    ],

    'anatomy' => [
        'url' => env('ANATOMY_WEB_URL', 'https://apotikmedicalcenter.my.id/anatomy/'),
    ],

];
