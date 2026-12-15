<?php

declare(strict_types=1);

return [
    'title' => 'Configura il tuo spazio di lavoro',
    'opens_in_new_tab' => '(si apre in una nuova scheda)',
    'assistant_prompt' => 'Sposta i miei clienti attuali in Relaticle: aggiungi ogni azienda e le persone con cui lavoro lì, e un\'opportunità per ogni trattativa ancora aperta.',
    'buttons' => [
        'add_client' => [
            'label' => 'Aggiungi un cliente',
            'prompt' => 'Voglio aggiungere un\'azienda con cui lavoro e le persone che ci lavorano. Chiedimi i dettagli.',
        ],
        'show_synced' => [
            'label' => 'Mostra le mie aziende sincronizzate',
            'prompt' => 'Mostrami le aziende sincronizzate dalla mia casella di posta.',
        ],
        'add_outside_email' => [
            'label' => 'Aggiungi qualcuno che non è nelle mie email',
            'prompt' => 'Voglio aggiungere una persona o un\'azienda che non è nelle mie email. Chiedimi i dettagli.',
        ],
        'upload_file' => [
            'label' => 'Carica il mio file',
        ],
        'connect_assistant' => [
            'label' => 'Collega Claude o ChatGPT',
            'prompt' => 'Come collego Claude o ChatGPT a questo spazio di lavoro?',
        ],
        'pick_first' => [
            'label' => 'Scegli con chi iniziare',
            'prompt' => 'Mostrami le aziende appena arrivate, così scelgo con chi iniziare a lavorare.',
        ],
        'later' => [
            'label' => 'Più tardi',
            'prompt' => 'Sceglierò più tardi con chi iniziare a lavorare.',
        ],
    ],
];
