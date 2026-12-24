<?php

declare(strict_types=1);

return [
    'connection' => [
        'fallback_name' => 'Un assistente IA',
    ],
    'consent' => [
        'title' => 'Autorizza :client',
        'intro' => [
            'one' => ':client chiede di collegarsi a :workspace.',
            'choose' => ':client chiede di collegarsi a uno dei tuoi spazi di lavoro.',
        ],
        'redirect' => 'Dopo l\'autorizzazione tornerai a :host. Continua solo se ti fidi di quel sito.',
        'signed_in_as' => 'Accesso effettuato come :email.',
        'invalid_resource' => 'Questa connessione ha chiesto l\'accesso a un server diverso. Relaticle autorizza solo connessioni al proprio server MCP.',
        'workspace' => [
            'heading' => 'Quale spazio di lavoro?',
            'description' => 'Per usarne uno diverso in seguito, revoca questo connettore e aggiungilo di nuovo.',
            'aria_label' => 'Selezione dello spazio di lavoro',
            'personal' => 'Personale',
            'paused' => 'In pausa. Abbonati per collegarti',
            'all_paused' => 'Tutti gli spazi di lavoro di questo account sono in pausa. Abbonati a un piano Cloud prima di collegarti. Un connettore autorizzato su uno spazio di lavoro in pausa non può leggere né scrivere alcun dato.',
            'none' => [
                'heading' => 'Non fai parte di nessuno spazio di lavoro.',
                'description' => 'Crea uno spazio di lavoro in Relaticle o unisciti a uno prima di autorizzare questo connettore.',
            ],
        ],
        'permissions' => [
            'records' => 'Record',
            'email' => 'Email',
            'heading' => ':client potrà',
            'read' => 'Leggere e cercare i tuoi record',
            'write' => 'Crearli e aggiornarli',
            'delete' => 'Eliminarli. Puoi ripristinare i record eliminati.',
            'email_read' => 'Leggere le email che puoi vedere in questo spazio di lavoro',
            'email_draft' => 'Salvare bozze di email che potrai rivedere',
            'email_send' => 'Inviare email a tuo nome, dopo un\'attesa durante la quale puoi annullare l\'invio',
            'none' => 'Il tuo ruolo in questo spazio di lavoro non consente nulla di ciò che :client ha richiesto.',
            'excluded' => 'Non può accedere agli altri tuoi spazi di lavoro, ai membri dello spazio di lavoro, alla fatturazione o alle impostazioni dell\'account.',
        ],
        'actions' => [
            'cancel' => 'Annulla',
            'authorize' => 'Autorizza',
            'authorizing' => 'Autorizzazione in corso...',
        ],
        'revoke_hint' => 'Puoi revocare questo connettore in qualsiasi momento dalla pagina Token di accesso.',
    ],
];
