<?php

declare(strict_types=1);

return [
    'past_due' => 'Pagamento in ritardo',
    'subscribed' => 'Abbonato',
    'enterprise' => 'Enterprise',
    'trialing' => 'In prova',
    'grandfathered' => 'Gratuito (legacy)',
    'subscription_ended' => 'Abbonamento terminato',
    'trial_ended' => 'Prova terminata',
    'granted' => 'Concesso',
    'free' => 'Gratuito',
    'descriptions' => [
        'past_due' => 'Abbonamento a pagamento il cui ultimo addebito non è riuscito. L\'accesso resta attivo finché Stripe non lo annulla.',
        'subscribed' => 'Paga Cloud Pro o Cloud Scale con un abbonamento Stripe attivo.',
        'enterprise' => 'Inserito a mano nel piano Enterprise. Non esiste un prezzo acquistabile in autonomia.',
        'trialing' => 'Prova Pro in corso, non ancora scaduta. Finora non è stato addebitato nulla.',
        'grandfathered' => 'Esisteva prima dell\'introduzione della fatturazione, quindi l\'accesso cloud resta gratuito per sempre.',
        'subscription_ended' => 'L\'abbonamento a pagamento è terminato e non resta nulla di attivo. L\'accesso cloud è sospeso finché il proprietario non si abbona di nuovo.',
        'trial_ended' => 'La prova Pro è scaduta senza un abbonamento. L\'accesso cloud è sospeso finché il proprietario non si abbona.',
        'granted' => 'Piano a pagamento assegnato a mano, senza abbonamento né prova.',
        'free' => 'Nessun abbonamento, prova o gratuità legacy. L\'accesso cloud è sospeso finché la fatturazione è attiva.',
    ],
];
