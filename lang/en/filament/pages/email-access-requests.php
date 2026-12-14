<?php

declare(strict_types=1);

return [
    'navigation_label' => 'Access requests',
    'filters' => [
        'direction' => 'Direction',
        'incoming' => 'Incoming',
        'outgoing' => 'Sent',
        'status' => 'Status',
    ],
    'statuses' => [
        'pending' => 'Pending',
        'approved' => 'Approved',
        'denied' => 'Denied',
        'cancelled' => 'Cancelled',
        'expired' => 'Expired',
    ],
    'columns' => [
        'requested_by' => 'Requested by',
        'sent_to' => 'Sent to',
        'email' => 'Email',
        'access' => 'Access',
        'requested' => 'Requested',
    ],
    'search' => [
        'placeholder' => 'Search requests…',
    ],
    'request' => [
        'requested_incoming' => 'requested access',
        'requested_outgoing' => 'you requested access',
        'unknown_user' => 'Unknown user',
        'email_unavailable' => 'The associated email is no longer available.',
    ],
    'empty' => [
        'filtered_heading' => [
            'pending' => 'No pending requests',
            'approved' => 'No approved requests',
            'denied' => 'No denied requests',
            'cancelled' => 'No cancelled requests',
            'expired' => 'No expired requests',
        ],
        'filtered_description' => 'Try a different filter or clear the active one.',
        'show_all' => 'Show all',
        'show_sent' => 'Show sent requests',
        'unavailable' => 'This request is unavailable.',
        'incoming_heading' => 'No incoming requests',
        'outgoing_heading' => 'No sent requests',
        'incoming_description' => 'When someone asks for access to one of your private emails, it will show up here.',
        'outgoing_description' => "You haven't asked for access to any emails yet.",
    ],
    'actions' => [
        'all_sent' => 'All sent requests',
        'open_email' => 'Open email',
        'deny' => [
            'label' => 'Deny',
            'modal_heading' => 'Deny access request',
            'modal_description' => "Deny :name's access request?",
            'modal_submit_label' => 'Deny',
        ],
        'cancel' => [
            'label' => 'Cancel request',
            'modal_heading' => 'Cancel access request',
            'modal_description' => "Withdraw your request for access to :name's email?",
            'keep' => 'Keep request',
            'modal_submit_label' => 'Cancel request',
        ],
        'fallback_user' => 'this user',
    ],
    'notifications' => [
        'approved' => 'Access request approved.',
        'denied' => 'Access request denied.',
        'cancelled' => 'Access request cancelled.',
        'no_longer_pending' => 'This request is no longer pending.',
    ],
];
