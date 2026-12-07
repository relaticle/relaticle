<?php

declare(strict_types=1);

return [
    'label' => 'Invia email',
    'notifications' => [
        'no_recipients' => [
            'title' => 'Nessun destinatario valido',
            'body' => 'Nessuna delle persone selezionate ha un indirizzo email.',
        ],
        'skipped' => [
            'title' => 'Alcuni destinatari sono stati esclusi',
            'body' => '{1}1 record selezionato non ha un indirizzo email e non è stato aggiunto.|[2,*]:count record selezionati non hanno un indirizzo email e non sono stati aggiunti.',
        ],
    ],
];
