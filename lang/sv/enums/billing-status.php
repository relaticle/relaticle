<?php

declare(strict_types=1);

return [
    'past_due' => 'Förfallen',
    'subscribed' => 'Prenumererar',
    'enterprise' => 'Enterprise',
    'trialing' => 'Testperiod',
    'grandfathered' => 'Befintlig gratisplan',
    'subscription_ended' => 'Prenumeration avslutad',
    'trial_ended' => 'Testperiod slut',
    'granted' => 'Tilldelad',
    'no_subscription' => 'Ingen prenumeration',
    'descriptions' => [
        'past_due' => 'Den senaste betalningen misslyckades. Åtkomsten förblir öppen tills Stripe avslutar prenumerationen.',
        'subscribed' => 'En prenumeration via Stripe ger åtkomst. Betalningshistoriken visar om den har betalats.',
        'enterprise' => 'Placerad på planen Enterprise manuellt. Det finns inget självbetjäningspris för den.',
        'trialing' => 'Arbetsytan befinner sig i en testperiod.',
        'grandfathered' => 'Fanns innan fakturering lanserades, så molnåtkomsten förblir kostnadsfri.',
        'subscription_ended' => 'Prenumerationen har avslutats. Molnåtkomsten är pausad tills ägaren prenumererar igen.',
        'trial_ended' => 'Testperioden gick ut utan prenumeration. Molnåtkomsten är pausad tills ägaren prenumererar.',
        'granted' => 'Tilldelad en betalplan manuellt, utan bakomliggande prenumeration eller testperiod.',
        'no_subscription' => 'Ingen prenumeration, testperiod eller befintlig gratisplan. Molnåtkomsten är pausad medan fakturering är aktiverad.',
    ],
];
