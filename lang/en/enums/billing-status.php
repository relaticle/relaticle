<?php

declare(strict_types=1);

return [
    'past_due' => 'Past due',
    'subscribed' => 'Subscribed',
    'enterprise' => 'Enterprise',
    'trialing' => 'Trial',
    'grandfathered' => 'Grandfathered',
    'subscription_ended' => 'Subscription ended',
    'trial_ended' => 'Trial ended',
    'granted' => 'Granted',
    'no_subscription' => 'No subscription',
    'descriptions' => [
        'past_due' => 'A payment is overdue. Access stays open until Stripe cancels the subscription.',
        'subscribed' => 'The subscription grants access. Check payment history for charges.',
        'enterprise' => 'Put on the Enterprise plan by hand. No self-serve price exists for it.',
        'trialing' => 'The workspace is in a trial period.',
        'grandfathered' => 'Existed before billing shipped, so hosted access stays free for good.',
        'subscription_ended' => 'The subscription ended. Hosted access is paused until the owner subscribes again.',
        'trial_ended' => 'Trial expired with no subscription. Hosted access is paused until the owner subscribes.',
        'granted' => 'Given a paid plan by hand, with no subscription or trial behind it.',
        'no_subscription' => 'No subscription, trial, or grandfathering. Hosted access is paused while billing is on.',
    ],
];
