<?php

declare(strict_types=1);

return [
    'title' => 'Suppressed addresses',
    'hint' => 'No sequence in this workspace sends email to these addresses on its own. A reminder still becomes a task, with a notice.',
    'address' => 'Email address',
    'add' => 'Suppress address',
    'added' => ':address is suppressed.',
    'search' => 'Search addresses',
    'empty' => 'No suppressed addresses',
    'no_results' => 'No matching addresses',
    'reason_unsubscribed' => 'Unsubscribed with the link',
    'reason_opted_out' => 'Opt-out recorded',
    'reason_bounced' => 'Hard bounce',
    'lift' => 'Lift',
    'lift_confirm' => 'Lift suppression',
    'lift_hint' => 'Sequences can send to this address again. Nothing restarts by itself.',
    'lift_admin' => 'An owner or admin can lift a suppression.',
    'lift_never' => 'An address that unsubscribed with the link stays suppressed.',
    'limited' => 'Showing the latest :count. Search to find an earlier address.',
];
