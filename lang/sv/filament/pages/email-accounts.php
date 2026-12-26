<?php

declare(strict_types=1);

return [
    'title' => 'E-post- och kalenderkonton',
    'navigation_label' => 'Konton',
    'subheading' => 'Hantera och synkronisera dina e-post- och kalenderkonton för att hålla ordning.',
    'actions' => [
        'connect_gmail' => 'Anslut Google-konto',
        'connect_azure' => 'Anslut Microsoft-konto',
        'manage' => 'Hantera',
        'reconnect' => 'Återanslut',
        'set_default' => 'Ange som standard',
        'retry_sync' => 'Försök synka igen',
        'disconnect' => 'Koppla bort konto',
        'sync_calendar' => [
            'enable_label' => 'Synkronisera kalender',
            'disable_label' => 'Inaktivera kalendersynk',
            'enable_heading' => 'Aktivera kalendersynkronisering',
            'disable_heading' => 'Inaktivera kalendersynkronisering',
            'disable_description' => 'Detta stoppar synkroniseringen av kalenderhändelser för det här kontot.',
            'enable_description' => 'Du skickas vidare till :provider för att ge kalenderåtkomst.',
            'fallback_provider' => 'leverantören',
        ],
        'sync_calendar_now' => 'Synkronisera nu',
        'reimport_history' => [
            'label' => 'Importera historik igen',
            'heading' => 'Importera kontohistorik igen?',
            'description' => 'Redan synkroniserad e-post och händelser finns kvar i Relaticle. Vi skapar saknade personer och företag enligt arbetsytans nuvarande inställning för postskapande och importerar meddelanden som ännu inte har sparats. Detta kan ta en stund i en stor brevlåda.',
        ],
        'retry_failed_import' => [
            'label' => 'Försök igen',
        ],
    ],
    'settings' => [
        'sync_inbox' => [
            'label' => 'Synkronisera inkorg',
            'helper_text' => 'Hämta e-post du tar emot till Relaticle.',
        ],
        'sync_sent' => [
            'label' => 'Synkronisera skickat',
            'helper_text' => 'Hämta e-post du skickar från det här kontot till Relaticle.',
        ],
        'hourly_send_limit' => [
            'label' => 'Utskicksgräns per timme',
            'placeholder' => 'Standard: :default',
            'helper_text' => 'Lämna tomt för att använda arbetsytans standard.',
        ],
        'daily_send_limit' => [
            'label' => 'Utskicksgräns per dag',
            'placeholder' => 'Standard: :default',
            'helper_text' => 'Lämna tomt för att använda arbetsytans standard.',
        ],
        'modal_heading' => 'Kontoinställningar',
        'submit_label' => 'Spara',
    ],
    'notifications' => [
        'connected' => [
            'title' => 'Konto anslutet.',
            'body' => 'E-post och möten visas allteftersom importen körs.',
        ],
        'cancelled' => [
            'title' => 'Inget anslöts. Du kan ansluta en brevlåda när som helst.',
        ],
        'limit_reached' => [
            'title' => '{1}Brevlådegräns nådd. Den här arbetsytan kan ansluta 1 brevlåda. Uppgradera för att ansluta fler.|[2,*]Brevlådegräns nådd. Den här arbetsytan kan ansluta :count brevlådor. Uppgradera för att ansluta fler.',
            'trial' => 'Gränsen för antal konton under testperioden har nåtts. Uppgradera nu för att synkronisera fler konton.',
            'upgrade' => 'Uppgradera',
        ],
        'calendar_sync_queued' => [
            'title' => 'Kalendersynkronisering startad.',
            'body' => 'Dina möten uppdateras på den här sidan när synkroniseringen är klar.',
        ],
        'disconnected' => [
            'title' => 'Konto bortkopplat.',
            'body' => 'Kontot och dess signaturer har tagits bort.',
        ],
        'default_set' => [
            'title' => 'Standardkonto uppdaterat.',
            'body' => ':email är nu ditt standardkonto för utskick.',
        ],
        'reimport_queued' => [
            'title' => 'Historikimport köad.',
            'body' => 'Personer och företag visas allteftersom importen körs. Du kan fortsätta använda Relaticle.',
        ],
        'sync_retry_queued' => [
            'title' => 'Nytt synkförsök köat.',
            'body' => 'Vi hämtar det som inte kunde sparas. Den här sidan uppdateras när det är klart.',
        ],
        'retry_failed_import_queued' => [
            'title' => 'Nytt försök köat.',
            'body' => 'Vi försöker importera meddelanden som misslyckades igen. Den här sidan uppdateras när det är klart.',
        ],
        'retry_failed_import_unavailable' => [
            'title' => 'Nytt försök inte tillgängligt',
            'body' => 'Det finns inga misslyckade importer att försöka igen för den här importen.',
        ],
    ],
    'default_badge' => 'Standard',
    'synced_at' => 'Synkroniserad :time',
    'in_sync' => 'Synkroniserad',
    'sync_error' => [
        'badge' => 'Synkproblem',
        'heading' => 'Vissa objekt kunde inte synkroniseras',
        'reasons' => [
            'google_mail_disabled' => 'Gmail är inte aktiverat för det här kontot i Google Workspace. Be din Google-administratör att aktivera det och återanslut sedan.',
            'microsoft_mailbox_not_enabled' => 'Det här Microsoft-kontot har ingen brevlåda som Relaticle kan läsa. Anslut det konto som innehåller din brevlåda i Outlook istället.',
        ],
    ],
    'importing' => 'Synkroniserar',
    'importing_percent' => ':percent%',
    'importing_count' => '{1}:count e-postmeddelande|[2,*]:count e-postmeddelanden',
    'statuses' => [
        'active' => 'Aktiv',
        'error' => 'Synkproblem',
        'disconnected' => 'Frånkopplad',
        'reauth_required' => 'Återanslutning krävs',
    ],
    'history_import' => [
        'processed' => ':processed av :total bearbetat',
        'successful_jobs' => ':count importerat',
    ],
    'history_import_failure' => [
        'max_attempts' => 'Det här meddelandet kunde inte sparas efter flera försök. Använd Försök igen ovan. Om det fortsätter misslyckas, vänta några minuter och försök igen.',
    ],
    'capabilities' => [
        'email' => 'E-post',
        'calendar' => 'Kalender',
    ],
    'not_connected' => [
        'inbox' => [
            'heading' => 'Skicka e-post i Relaticle',
            'description' => 'Anslut ditt e-postkonto för att läsa och svara utan att lämna Relaticle. Du får även massutskick, mallar och bilagor.',
        ],
        'record' => [
            'heading' => 'Samla e-post på posten',
            'description' => 'Anslut ditt e-postkonto för att se alla konversationer med den här posten och svara med ett klick.',
        ],
        'meetings' => [
            'heading' => 'Se dina möten i Relaticle',
            'description' => 'Anslut ditt konto för att följa möten tillsammans med dina CRM-poster.',
        ],
    ],
];
