<?php

declare(strict_types=1);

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

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URI'),
    ],

    'microsoft' => [
        'client_id' => env('MICROSOFT_CLIENT_ID'),
        'client_secret' => env('MICROSOFT_CLIENT_SECRET'),
        'redirect' => '/auth/callback/microsoft',
    ],

    'fathom' => [
        'site_id' => env('FATHOM_ANALYTICS_SITE_ID'),
    ],

    'indexnow' => [
        'key' => env('INDEXNOW_KEY'),
    ],

    'turnstile' => [
        'key' => env('TURNSTILE_SITE_KEY'),
        'secret' => env('TURNSTILE_SECRET_KEY'),
    ],

    'discord' => [
        'invite_url' => env('DISCORD_INVITE_URL'),
    ],

    'email_summary' => [
        'provider' => env('EMAIL_SUMMARY_PROVIDER', 'openai'),
        'model' => env('EMAIL_SUMMARY_MODEL', 'gpt-4o-mini'),
    ],

    'gmail' => [
        'client_id' => env('GMAIL_CLIENT_ID'),
        'client_secret' => env('GMAIL_CLIENT_SECRET'),
        'redirect' => env('GMAIL_REDIRECT_URI'),
    ],

    'azure' => [
        'client_id' => env('AZURE_CLIENT_ID'),
        'client_secret' => env('AZURE_CLIENT_SECRET'),
        'redirect' => env('AZURE_REDIRECT_URI'),
        'tenant' => env('AZURE_TENANT_ID'),
        'proxy' => env('PROXY'),
    ],

    'stripe' => [
        'managed_payments' => (bool) env('STRIPE_MANAGED_PAYMENTS', true),
        'complimentary_ai_subscriptions' => array_values(array_filter(array_map(
            trim(...),
            explode(',', (string) env('STRIPE_COMPLIMENTARY_AI_SUBSCRIPTIONS')),
        ))),
        'prices' => [
            'pro_monthly' => env('STRIPE_PRICE_PRO_MONTHLY'),
            'pro_yearly' => env('STRIPE_PRICE_PRO_YEARLY'),
            'scale_monthly' => env('STRIPE_PRICE_SCALE_MONTHLY'),
            'scale_yearly' => env('STRIPE_PRICE_SCALE_YEARLY'),
        ],
        'products' => [
            'enterprise' => env('STRIPE_PRODUCT_ENTERPRISE') ?: null,
        ],
        'portal_configurations' => [
            'managed' => env('STRIPE_PORTAL_CONFIGURATION_MANAGED') ?: null,
        ],
        'managed_days_until_due' => (int) (env('STRIPE_MANAGED_DAYS_UNTIL_DUE') ?: 30),
        'credit_packs' => [
            'small' => ['price' => env('STRIPE_PRICE_CREDITS_1K'), 'credits' => 1_000],
            'large' => ['price' => env('STRIPE_PRICE_CREDITS_5K'), 'credits' => 5_000],
            'bulk' => ['price' => env('STRIPE_PRICE_CREDITS_20K'), 'credits' => 20_000],
        ],
    ],

    'logo_finder' => [
        'url' => env('LOGO_FINDER_URL'),
        'key' => env('LOGO_FINDER_KEY'),
    ],

    'brandfetch' => [
        'client_id' => env('BRANDFETCH_CLIENT_ID'),
    ],
];
