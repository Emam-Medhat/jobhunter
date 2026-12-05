<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'openai' => ['key' => env('OPENAI_API_KEY')],
    'anthropic' => ['key' => env('ANTHROPIC_API_KEY')],
    'gemini' => ['key' => env('GEMINI_API_KEY')],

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

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],


    // Credentials come from the server environment (or a vault), never from chat or source control.
    'usajobs' => ['key' => env('USAJOBS_API_KEY'), 'email' => env('USAJOBS_USER_AGENT_EMAIL')],
    'jooble' => ['key' => env('JOOBLE_API_KEY')],
    'companies_house' => [
        'key' => env('COMPANIES_HOUSE_KEY'),
    ],

    /*
    | Sign-in with a third-party account. Every value comes from the environment: with an empty
    | client id the provider is simply not offered (see config/oauth.php). The redirect string is
    | the exact value registered on the provider's console and must match it character for
    | character; the fallback is APP_URL plus the callback path, which is what the host uses.
    */
    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URI') ?: rtrim((string) env('APP_URL'), '/').'/auth/google/callback',
    ],

    'linkedin-openid' => [
        'client_id' => env('LINKEDIN_CLIENT_ID'),
        'client_secret' => env('LINKEDIN_CLIENT_SECRET'),
        'redirect' => env('LINKEDIN_REDIRECT_URI') ?: rtrim((string) env('APP_URL'), '/').'/auth/linkedin/callback',
    ],

    'github' => [
        'client_id' => env('GITHUB_CLIENT_ID'),
        'client_secret' => env('GITHUB_CLIENT_SECRET'),
        'redirect' => env('GITHUB_REDIRECT_URI') ?: rtrim((string) env('APP_URL'), '/').'/auth/github/callback',
    ],
];
