<?php

declare(strict_types=1);

return [
    'live' => env('ENRICHMENT_LIVE', false) === true,
    'allowance' => (int) env('ENRICHMENT_ALLOWANCE', 500),
    'treg' => [
        'token' => env('ENRICHMENT_TREG_TOKEN'),
        'org' => env('ENRICHMENT_TREG_ORG'),
        'daily_micro' => env('ENRICHMENT_TREG_DAILY_MICRO'),
    ],
    // Many unrelated sites share these hosts, so a finder would describe the platform, not the company.
    'shared_hosts' => [
        'github.io', 'wixsite.com', 'wordpress.com', 'blogspot.com', 'notion.site', 'webflow.io', 'carrd.co', 'substack.com', 'sites.google.com',
    ],
];
