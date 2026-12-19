<?php

declare(strict_types=1);

return [
    'title' => 'Token di accesso',
    'sections' => [
        'create' => [
            'title' => 'Crea token di accesso',
            'description' => 'I token di accesso consentono a servizi di terze parti e agenti IA di autenticarsi nella nostra applicazione per tuo conto.',
        ],
        'manage' => [
            'title' => 'Gestisci token di accesso',
            'description' => 'Puoi eliminare i token esistenti che non ti servono più.',
        ],
    ],
    'form' => [
        'name' => 'Nome del token',
        'workspace' => 'Spazio di lavoro',
        'expiration' => 'Scadenza',
        'expiration_placeholder' => 'Seleziona la scadenza...',
        'permissions' => 'Autorizzazioni',
        'token' => 'Token',
    ],
    'table' => [
        'columns' => [
            'name' => 'Nome',
            'workspace' => 'Spazio di lavoro',
            'abilities' => 'Autorizzazioni',
            'expires_at' => 'Scadenza',
            'last_used_at' => 'Ultimo utilizzo',
            'created_at' => 'Creato',
        ],
        'placeholders' => [
            'no_workspace' => '—',
            'never' => 'Mai',
        ],
    ],
    'actions' => [
        'create' => 'Crea',
    ],
    'permissions' => [
        'all' => 'Tutte',
        'read' => 'Lettura',
        'create' => 'Creazione',
        'update' => 'Aggiornamento',
        'delete' => 'Eliminazione',
        'email_read' => 'Lettura email',
        'email_draft' => 'Bozze email',
        'email_send' => 'Invio email',
        'enrichment' => 'Cerca profili LinkedIn',
        'enrichment_description' => 'Condividere dati con i servizi di ricerca per trovare e salvare URL LinkedIn entro il limite mensile.',
        'enrichment_requires' => 'Seleziona anche :read e :update.',
    ],
    'modals' => [
        'show_token' => [
            'title' => 'Token di accesso',
            'description' => 'Copia il tuo nuovo token di accesso. Per la tua sicurezza, non verrà più mostrato.',
            'cancel_label' => 'Chiudi',
            'copy_to_clipboard_tooltip' => 'Copia negli appunti',
            'copied_tooltip' => 'Copiato!',
        ],
        'permissions' => [
            'title' => 'Autorizzazioni del token di accesso',
            'action_label' => 'Autorizzazioni',
            'tooltip' => 'Modifica autorizzazioni',
            'heading' => 'Autorizzazioni: :name',
        ],
        'delete' => [
            'title' => 'Elimina token di accesso',
            'description' => 'Vuoi davvero eliminare questo token di accesso?',
        ],
    ],
    'expirations' => [
        1 => '1 giorno',
        7 => '7 giorni',
        30 => '30 giorni',
        60 => '60 giorni',
        90 => '90 giorni',
        180 => '180 giorni',
        365 => '1 anno',
        0 => 'Nessuna scadenza',
    ],
    'notifications' => [
        'workspace_not_member' => 'Non fai parte di questo spazio di lavoro.',
        'permissions_updated' => 'Autorizzazioni del token di accesso aggiornate.',
        'deleted' => 'Token di accesso eliminato.',
    ],
    'empty_state' => [
        'heading' => 'Nessun token di accesso',
        'description' => 'Crea un token qui sopra per iniziare.',
    ],
    'connectors' => [
        'title' => 'Connettori IA',
        'description' => 'Assistenti e app, come Claude, ChatGPT e Maxforms, che hai collegato tramite la schermata di consenso. Se ne revochi uno, il suo accesso viene invalidato immediatamente.',
        'columns' => [
            'name' => 'Connettore',
            'workspace' => 'Spazio di lavoro',
            'active_tokens' => 'Token attivi',
        ],
        'actions' => [
            'revoke' => 'Revoca',
        ],
        'modals' => [
            'revoke' => [
                'title' => 'Revoca connettore',
                'description' => 'L\'assistente perderà subito l\'accesso a questo spazio di lavoro. Puoi ricollegarlo in qualsiasi momento.',
            ],
        ],
        'notifications' => [
            'revoked' => 'Connettore revocato.',
        ],
        'empty_state' => [
            'heading' => 'Nessun connettore IA',
            'description' => 'Collega Relaticle da Claude o ChatGPT e il connettore comparirà qui.',
        ],
    ],
    'integrations' => [
        'heading' => 'Cosa fare ora',
        'api_link' => 'API REST',
        'api_description' => 'Gestisci i dati del CRM in modo programmatico.',
        'mcp_link' => 'Server MCP',
        'mcp_description' => 'Collega assistenti IA come Claude.',
        'forms_link' => 'Moduli web',
        'forms_description' => 'Trasforma gli invii dei moduli in record con Maxforms.',
    ],
    'user_menu' => 'Token di accesso',
];
