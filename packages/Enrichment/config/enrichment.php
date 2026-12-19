<?php

declare(strict_types=1);

return [
    'live' => filter_var(env('ENRICHMENT_LIVE', false), FILTER_VALIDATE_BOOLEAN),
    'allowance' => (int) env('ENRICHMENT_ALLOWANCE', 500),
    'treg' => [
        'token' => env('ENRICHMENT_TREG_TOKEN'),
        'org' => env('ENRICHMENT_TREG_ORG'),
        'daily_micro' => env('ENRICHMENT_TREG_DAILY_MICRO'),
    ],
    // Web agent runs only on Anthropic, so the default keeps it available.
    'autofill' => [
        'provider' => env('ENRICHMENT_AUTOFILL_PROVIDER', 'anthropic'),
    ],
    // Many unrelated sites share these hosts, so a finder would describe the platform, not the company.
    // The suffix list's private section adds more. "blogspot.*" matches that label under any public suffix.
    'shared_hosts' => [
        'github.io', 'wixsite.com', 'wordpress.com', 'blogspot.*', 'notion.site', 'webflow.io', 'carrd.co', 'substack.com', 'sites.google.com',
    ],
];
