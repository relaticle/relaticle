<?php

declare(strict_types=1);

return [
    'past_due' => 'Pagamento in ritardo',
    'subscribed' => 'Abbonato',
    'enterprise' => 'Enterprise',
    'trialing' => 'In prova',
    'grandfathered' => 'Condizioni precedenti',
    'subscription_ended' => 'Abbonamento terminato',
    'trial_ended' => 'Prova terminata',
    'granted' => 'Concesso',
    'no_subscription' => 'Nessun abbonamento',
    'descriptions' => [
        'past_due' => 'L’ultimo pagamento non è andato a buon fine. L’accesso continua finché Stripe non annulla l’abbonamento.',
        'subscribed' => 'Un abbonamento Stripe consente l’accesso. La cronologia dei pagamenti dell’abbonamento mostra se è stato pagato.',
        'enterprise' => 'Inserito a mano nel piano Enterprise. Non esiste un prezzo acquistabile in autonomia.',
        'trialing' => 'Lo spazio di lavoro è in prova.',
        'grandfathered' => 'Esisteva prima dell\'introduzione della fatturazione, quindi l\'accesso cloud resta gratuito per sempre.',
        'subscription_ended' => 'L’abbonamento è terminato. L’accesso è sospeso finché il proprietario non si abbona di nuovo.',
        'trial_ended' => 'La prova è scaduta senza un abbonamento. L\'accesso cloud è sospeso finché il proprietario non si abbona.',
        'granted' => 'Piano a pagamento assegnato a mano, senza abbonamento né prova.',
        'no_subscription' => 'Nessun abbonamento, prova o gratuità legacy. L\'accesso cloud è sospeso finché la fatturazione è attiva.',
    ],
];
