<?php

declare(strict_types=1);

return [
    // The Relaticle HQ workspace that cloud:sync-good-users writes to. Unset, the weekly sync stays off.
    'workspace_id' => env('RELATICLE_HQ_WORKSPACE_ID'),

    'signed_up_since' => '2026-06-01',
];
