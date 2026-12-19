<?php

declare(strict_types=1);

return [
    'title' => 'Åtkomsttoken',

    'sections' => [
        'create' => [
            'title' => 'Skapa åtkomsttoken',
            'description' => 'Åtkomsttoken låter tredjepartstjänster och AI-agenter autentisera sig mot vår applikation å dina vägnar.',
        ],
        'manage' => [
            'title' => 'Hantera åtkomsttoken',
            'description' => 'Du kan ta bort befintliga token om de inte längre behövs.',
        ],
    ],

    'form' => [
        'name' => 'Namn på token',
        'workspace' => 'Arbetsyta',
        'expiration' => 'Giltighetstid',
        'expiration_placeholder' => 'Välj giltighetstid...',
        'permissions' => 'Behörigheter',
        'token' => 'Token',
    ],

    'table' => [
        'columns' => [
            'name' => 'Namn',
            'workspace' => 'Arbetsyta',
            'abilities' => 'Behörigheter',
            'expires_at' => 'Går ut',
            'last_used_at' => 'Senast använd',
            'created_at' => 'Skapad',
        ],
        'placeholders' => [
            'no_workspace' => '—',
            'never' => 'Aldrig',
        ],
    ],

    'actions' => [
        'create' => 'Skapa',
    ],

    'permissions' => [
        'all' => 'Alla',
        'read' => 'Läsa',
        'create' => 'Skapa',
        'update' => 'Uppdatera',
        'delete' => 'Ta bort',
        'email_read' => 'Läsa e-post',
        'email_draft' => 'Skapa e-postutkast',
        'email_send' => 'Skicka e-post',
        'enrichment' => 'Hitta LinkedIn-profiler',
        'enrichment_description' => 'Dela uppgifter med sökleverantörer för att hitta och spara LinkedIn-adresser inom din månadsgräns.',
        'enrichment_requires' => 'Välj även :read och :update.',
    ],

    'modals' => [
        'show_token' => [
            'title' => 'Åtkomsttoken',
            'description' => 'Kopiera din nya åtkomsttoken. Av säkerhetsskäl visas den inte igen.',
            'cancel_label' => 'Stäng',
            'copy_to_clipboard_tooltip' => 'Kopiera till urklipp',
            'copied_tooltip' => 'Kopierat!',
        ],
        'permissions' => [
            'title' => 'Behörigheter för åtkomsttoken',
            'action_label' => 'Behörigheter',
            'tooltip' => 'Redigera behörigheter',
            'heading' => 'Behörigheter: :name',
        ],
        'delete' => [
            'title' => 'Ta bort åtkomsttoken',
            'description' => 'Vill du ta bort den här åtkomsttoken?',
        ],
    ],

    'expirations' => [
        '1' => '1 dag',
        '7' => '7 dagar',
        '30' => '30 dagar',
        '60' => '60 dagar',
        '90' => '90 dagar',
        '180' => '180 dagar',
        '365' => '1 år',
        '0' => 'Ingen utgångstid',
    ],

    'notifications' => [
        'workspace_not_member' => 'Du tillhör inte den här arbetsytan.',
        'permissions_updated' => 'Behörigheterna för åtkomsttoken uppdaterades.',
        'deleted' => 'Åtkomsttoken togs bort.',
    ],

    'empty_state' => [
        'heading' => 'Inga åtkomsttoken',
        'description' => 'Skapa en token ovan för att komma igång.',
    ],

    'connectors' => [
        'title' => 'AI-kopplingar',
        'description' => 'Assistenter och appar, som Claude, ChatGPT och Maxforms, som du har anslutit via samtyckesskärmen. Om du återkallar en koppling upphör åtkomsten omedelbart.',
        'columns' => [
            'name' => 'Koppling',
            'workspace' => 'Arbetsyta',
            'active_tokens' => 'Aktiva token',
        ],
        'actions' => [
            'revoke' => 'Återkalla',
        ],
        'modals' => [
            'revoke' => [
                'title' => 'Återkalla koppling',
                'description' => 'Assistenten förlorar omedelbart åtkomst till den här arbetsytan. Du kan ansluta den igen när som helst.',
            ],
        ],
        'notifications' => [
            'revoked' => 'Kopplingen återkallades.',
        ],
        'empty_state' => [
            'heading' => 'Inga AI-kopplingar',
            'description' => 'Anslut Relaticle från Claude eller ChatGPT så visas kopplingen här.',
        ],
    ],

    'integrations' => [
        'heading' => 'Nästa steg',
        'api_link' => 'REST API',
        'api_description' => 'Hantera CRM-data programmatiskt.',
        'mcp_link' => 'MCP-server',
        'mcp_description' => 'Anslut AI-assistenter som Claude.',
        'forms_link' => 'Webbformulär',
        'forms_description' => 'Omvandla formulärsvar till poster med Maxforms.',
    ],

    'user_menu' => 'Åtkomsttoken',
];
