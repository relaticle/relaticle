<?php

declare(strict_types=1);

return [
    'action' => 'Enrich',
    'find' => 'Find LinkedIn profile',
    'simulation' => 'Simulation only. No data leaves Relaticle. This uses one of HQ’s :limit monthly test lookups.',
    'email' => 'Descovo via Treg: :email',
    'fallback' => 'If email finds no match, HarvestAPI via Treg: :inputs',
    'review' => 'Choose a profile to save only its LinkedIn URL. These suggestions are simulated and expire in 10 minutes.',
    'profile' => 'LinkedIn profile',
    'open' => 'Open profile',
    'save' => 'Save LinkedIn URL',
    'dismiss' => 'Dismiss',
    'saved' => 'LinkedIn URL saved.',
    'choose' => 'Select a profile before saving.',
    'restricted' => 'Lookup restricted. This person needs an independently approved email and no active restrictions.',
    'busy' => 'A lookup is already running. Try again when it finishes.',
    'limit' => 'HQ has used all its test lookups for this month. The allowance resets on the first day of the month at 00:00 UTC.',
    'expired' => 'This review expired or closed. Start a new lookup.',
    'failed' => 'The lookup failed. Try again.',
    'changed' => 'This person or their approval changed. Review the record before trying again.',
    'empty' => 'No matching LinkedIn profile found.',
    'edit_conflict' => 'Someone changed the LinkedIn URL. Review the latest value before saving your changes.',
    'evidence' => [
        'email' => 'Found by email.',
        'name_match' => 'Name matches.',
        'name_missing' => 'No full name to compare.',
        'name_conflict' => 'The name does not match.',
        'company_current' => 'Current employer matches.',
        'company_former' => 'Previously worked at :company.',
        'company_former_unnamed' => 'A former employer matches.',
        'company_none' => 'No employer match found.',
    ],
];
