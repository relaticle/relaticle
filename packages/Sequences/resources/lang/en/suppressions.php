<?php

declare(strict_types=1);

return [
    'title' => 'Do-not-email list',
    'hint' => 'Sequences never email these addresses on their own. An email reminder still becomes a task, with a notice.',
    'address' => 'Email address',
    'add' => 'Add address',
    'added' => 'Sequences no longer email :address.',
    'invalid' => 'Enter a complete email address, such as name@company.com.',
    'search' => 'Search addresses',
    'empty' => 'No addresses yet',
    'empty_hint' => 'Addresses that unsubscribe, bounce for good or are added here show up in this list.',
    'no_results' => 'No matching addresses',
    'reason_unsubscribed' => 'Unsubscribed with the link',
    'reason_opted_out' => 'Opt-out recorded',
    'reason_bounced' => 'Hard bounce',
    'lift' => 'Remove',
    'lift_confirm' => 'Remove from list',
    'lift_hint' => 'Sequences can email this address again. Nothing restarts by itself.',
    'lifted' => 'The address is off the list.',
    'lift_admin' => 'Only an owner or admin can remove an address.',
    'lift_never' => 'An address that unsubscribed with the link stays on the list.',
    'limited' => 'Showing the latest :count. Search to find an earlier address.',
];
