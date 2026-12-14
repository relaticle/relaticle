<?php

declare(strict_types=1);

return [
    'actions' => [
        'manage_sharing' => [
            'label' => 'Condivisione',
            'modal_heading' => 'Impostazioni di condivisione',
            'submit' => 'Salva',
        ],
        'summarize_thread' => [
            'label' => 'Riassumi conversazione',
            'modal_heading' => 'Riepilogo IA della conversazione',
            'empty' => 'Nessun riepilogo disponibile per questa conversazione.',
            'failed' => 'Il provider IA non è riuscito a generare un riepilogo. Riprova più tardi.',
            'generated' => 'Generato :time',
            'copy' => 'Copia',
            'copied' => 'Copiato',
        ],
        'request_access' => [
            'label' => 'Richiedi l\'accesso',
            'modal_heading' => 'Richiedi l\'accesso',
            'scope' => 'Se la richiesta viene approvata, solo tu avrai accesso e solo a questa email.',
            'recipient' => ':name riceverà la tua richiesta.',
            'submit' => 'Invia richiesta',
            'waiting' => 'In attesa di :name',
        ],
        'approve_access_request' => [
            'modal_heading' => 'Approva la richiesta di accesso',
        ],
        'deny_access_request' => [
            'modal_heading' => 'Rifiuta la richiesta di accesso',
        ],
    ],
    'fields' => [
        'privacy_tier' => [
            'label' => 'Chi può vedere questa email?',
        ],
        'shares' => [
            'label' => 'Condividi con colleghi specifici',
        ],
        'shared_with' => [
            'label' => 'Membro del team',
        ],
        'tier' => [
            'label' => 'Livello di accesso',
        ],
        'tier_requested' => [
            'label' => 'Livello di accesso richiesto',
            'full' => 'Email completa',
            'descriptions' => [
                'subject' => 'Puoi vedere l’oggetto, ma non il corpo del messaggio né gli allegati.',
                'full' => 'Puoi leggere l’oggetto e il corpo del messaggio e aprire gli allegati.',
            ],
        ],
    ],
    'empty' => [
        'heading' => 'Nessuna email',
        'description' => 'Questo record non ha email, oppure potrebbero essere nascoste a causa delle autorizzazioni.',
        'compose' => 'Scrivi',
    ],
    'protected' => [
        'heading' => 'Niente da mostrare qui',
        'description' => 'Questo record è protetto. Le sue email e riunioni restano nascoste qui.',
    ],
    'blocked' => [
        'heading' => 'Niente da mostrare qui',
        'description' => 'Questo record è bloccato. Le sue email e riunioni restano nascoste qui.',
    ],
    'notifications' => [
        'sharing_saved' => [
            'title' => 'Impostazioni di condivisione salvate.',
        ],
        'sharing_unavailable' => [
            'title' => 'Le impostazioni sulla privacy impediscono di condividere questa email.',
        ],
        'pending_request' => [
            'title' => 'Hai già una richiesta in attesa per questa email.',
        ],
        'access_request_sent' => [
            'title' => 'Richiesta di accesso inviata.',
        ],
        'access_request_approved' => [
            'title' => 'Richiesta di accesso approvata.',
        ],
        'access_request_denied' => [
            'title' => 'Richiesta di accesso rifiutata.',
        ],
    ],
];
