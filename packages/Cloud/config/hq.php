<?php

declare(strict_types=1);

return [
    // The Relaticle HQ workspace that cloud:sync-good-users writes to. Unset, the daily sync stays off.
    'workspace_id' => env('RELATICLE_HQ_WORKSPACE_ID'),

    'signed_up_since' => '2026-06-01',

    'linkedin_live' => env('HQ_LINKEDIN_LIVE', false) === true,
    'linkedin_key' => env('HQ_LINKEDIN_KEY'),
    'treg_token' => env('HQ_TREG_TOKEN'),
    'treg_org' => env('HQ_TREG_ORG'),
    'treg_daily_micro' => env('HQ_TREG_DAILY_MICRO'),
];
