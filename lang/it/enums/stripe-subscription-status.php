<?php

declare(strict_types=1);

return [
    'active' => 'Attivo',
    'trialing' => 'In prova',
    'past_due' => 'Pagamento in ritardo',
    'unpaid' => 'Non pagato',
    'canceled' => 'Annullato',
    'incomplete' => 'Incompleto',
    'incomplete_expired' => 'Incompleto scaduto',
    'paused' => 'In pausa',
    'descriptions' => [
        'active' => 'Pagato e in regola. L\'ultima fattura è stata addebitata correttamente.',
        'trialing' => 'In un periodo di prova Stripe. Finora non è stato addebitato nulla.',
        'past_due' => 'Il pagamento dell\'ultima fattura non è riuscito. Stripe sta riprovando e l\'accesso resta attivo finché non rinuncia.',
        'unpaid' => 'Stripe ha esaurito i tentativi e ha smesso di riprovare. L\'accesso è stato revocato.',
        'canceled' => 'Terminato. Non verranno emesse altre fatture.',
        'incomplete' => 'Il primo pagamento non è mai stato completato, quindi l\'abbonamento non è mai partito.',
        'incomplete_expired' => 'Il primo pagamento è stato abbandonato e Stripe ha fatto scadere il tentativo.',
        'paused' => 'In pausa alla fine di una prova che non ha raccolto alcun metodo di pagamento.',
    ],
];
