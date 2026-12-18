<?php

declare(strict_types=1);

return [
    'connection' => [
        'fallback_name' => 'En AI-assistent',
    ],

    'consent' => [
        'title' => 'Auktorisera :client',
        'intro' => [
            'one' => ':client ber om att få ansluta till :workspace.',
            'choose' => ':client ber om att få ansluta till en av dina arbetsytor.',
        ],
        'redirect' => 'När du har auktoriserat skickas du tillbaka till :host. Fortsätt bara om du litar på den webbplatsen.',
        'signed_in_as' => 'Inloggad som :email.',
        'invalid_resource' => 'Den här anslutningen begärde åtkomst till en annan server. Relaticle auktoriserar endast anslutningar till sin egen MCP-server.',

        'workspace' => [
            'heading' => 'Vilken arbetsyta?',
            'description' => 'Om du vill använda en annan senare återkallar du kopplingen och lägger till den igen.',
            'aria_label' => 'Val av arbetsyta',
            'personal' => 'Personlig',
            'paused' => 'Pausad. Prenumerera för att ansluta',
            'all_paused' => 'Alla arbetsytor på det här kontot är pausade. Prenumerera på en Cloud-plan innan du ansluter. En koppling som auktoriserats mot en pausad arbetsyta kan inte läsa eller skriva data.',
            'none' => [
                'heading' => 'Du tillhör ingen arbetsyta.',
                'description' => 'Skapa eller gå med i en arbetsyta i Relaticle innan du auktoriserar den här kopplingen.',
            ],
        ],

        'permissions' => [
            'heading' => ':client kommer att kunna',
            'read' => 'Läsa och söka i dina poster',
            'write' => 'Skapa och uppdatera dem',
            'delete' => 'Ta bort dem. Du kan återställa borttagna poster.',
            'email_read' => 'Läsa e-post som du kan se i den här arbetsytan',
            'email_draft' => 'Spara e-postutkast som du kan granska',
            'email_send' => 'Skicka e-post som dig, efter en fördröjning där du kan avbryta',
            'none' => 'Din roll i den här arbetsytan tillåter inget av det som :client begärde.',
            'excluded' => 'Den kan inte nå dina andra arbetsytor, medlemmar i arbetsytan, fakturering eller kontoinställningar.',
        ],

        'actions' => [
            'cancel' => 'Avbryt',
            'authorize' => 'Auktorisera',
            'authorizing' => 'Auktoriserar...',
        ],

        'revoke_hint' => 'Återkalla den här kopplingen när som helst på sidan Åtkomsttoken.',
    ],
];
