<?php

declare(strict_types=1);

return [

    'cloud' => filter_var(env('RELATICLE_CLOUD', false), FILTER_VALIDATE_BOOLEAN),

    'contact' => [
        'email' => env('CONTACT_EMAIL', 'hello@relaticle.com'),
    ],

    'update_check' => [
        'enabled' => filter_var(env('RELATICLE_UPDATE_CHECK', true), FILTER_VALIDATE_BOOLEAN),
        'url' => env('RELATICLE_UPDATE_CHECK_URL', 'https://relaticle.com/self-hosted/update-check'),
    ],

    'enterprise' => [
        'starting_price_yearly' => 20_000,
    ],

    'scale' => [
        'price_monthly' => 59,
        'price_yearly' => 588,
    ],

    'pro' => [
        'price_monthly' => 24,
        'price_yearly' => 228,
    ],

    'company' => [
        'name' => env('RELATICLE_COMPANY_NAME', 'Relaticle'),
        'address' => env('RELATICLE_COMPANY_ADDRESS', ''),
    ],

    'legal' => [
        'privacy_url' => env('RELATICLE_PRIVACY_URL') ?: null,
        'terms_url' => env('RELATICLE_TERMS_URL') ?: null,
        'contact_url' => env('RELATICLE_CONTACT_URL') ?: null,
    ],

    'deletion' => [
        'grace_period_days' => 30,
        'reminder_days_before' => 5,
    ],

    /*
    |--------------------------------------------------------------------------
    | Workspaces
    |--------------------------------------------------------------------------
    |
    | How many workspaces one user may own. Workspaces they were invited into
    | belong to someone else and never count. A workspace scheduled for
    | deletion still occupies a slot until the grace period above elapses.
    |
    */

    'workspaces' => [
        'max_owned_per_user' => (int) env('RELATICLE_MAX_OWNED_WORKSPACES', 10),
    ],

    /*
    |--------------------------------------------------------------------------
    | Sign-up Ceilings
    |--------------------------------------------------------------------------
    |
    | How many accounts email sign-up may create: from one IP address in a
    | day, and across the whole install in an hour. They apply only while the
    | sign-up challenge feature is on. Google and Microsoft sign-in never
    | count. Zero turns a ceiling off.
    |
    */

    'signup' => [
        'max_per_ip_per_day' => (int) env('RELATICLE_SIGNUP_MAX_PER_IP_PER_DAY', 3),
        'max_per_hour' => (int) env('RELATICLE_SIGNUP_MAX_PER_HOUR', 5),
    ],

    /*
    |--------------------------------------------------------------------------
    | Horizon Access
    |--------------------------------------------------------------------------
    |
    | Comma-separated list of email addresses allowed to open the Horizon
    | dashboard outside the local environment. Empty denies everyone, so a
    | deployment that never sets this exposes nothing.
    |
    */

    'horizon' => [
        'admin_emails' => array_values(array_filter(array_map(
            trim(...),
            explode(',', (string) env('HORIZON_ADMIN_EMAILS', '')),
        ))),
    ],

    'features' => [
        'account_deletion' => (bool) env('RELATICLE_FEATURE_ACCOUNT_DELETION', false),
        'onboard_seed' => (bool) env('RELATICLE_FEATURE_ONBOARD_SEED', true),
        'social_auth' => (bool) env('RELATICLE_FEATURE_SOCIAL_AUTH', true),
        'documentation' => (bool) env('RELATICLE_FEATURE_DOCUMENTATION', true),
        'email_integration' => (bool) env('RELATICLE_FEATURE_EMAIL_INTEGRATION', false),
        'billing' => (bool) env('RELATICLE_FEATURE_BILLING', false),
        'signup_challenge' => (bool) env('RELATICLE_FEATURE_SIGNUP_CHALLENGE', false),
        'support_menu' => (bool) env('RELATICLE_FEATURE_SUPPORT_MENU', false),
        'blog' => (bool) env('RELATICLE_FEATURE_BLOG', false),
        'setup_conversation' => (bool) env('RELATICLE_FEATURE_SETUP_CONVERSATION', true),
        'react_companies' => array_values(array_filter(array_map(trim(...), explode(',', (string) env('RELATICLE_FEATURE_REACT_COMPANIES', ''))))),
    ],

];
