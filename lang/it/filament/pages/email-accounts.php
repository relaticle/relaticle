<?php

declare(strict_types=1);

return [
    'title' => 'Account email e calendario',
    'navigation_label' => 'Account',
    'subheading' => 'Gestisci e sincronizza i tuoi account email e calendario per tenere tutto in ordine.',
    'actions' => [
        'connect_gmail' => 'Collega account Google',
        'connect_azure' => 'Collega account Microsoft',
        'manage' => 'Gestisci',
        'reconnect' => 'Ricollega',
        'set_default' => 'Imposta come predefinito',
        'retry_sync' => 'Riprova la sincronizzazione',
        'disconnect' => 'Disconnetti account',
        'sync_calendar' => [
            'enable_label' => 'Sincronizza calendario',
            'disable_label' => 'Disattiva la sincronizzazione del calendario',
            'enable_heading' => 'Attiva la sincronizzazione del calendario',
            'disable_heading' => 'Disattiva la sincronizzazione del calendario',
            'disable_description' => 'La sincronizzazione degli eventi del calendario per questo account verrà interrotta.',
            'enable_description' => 'Ti reindirizzeremo per concedere l\'accesso al calendario tramite :provider.',
            'fallback_provider' => 'il provider',
        ],
        'sync_calendar_now' => 'Sincronizza ora',
        'reimport_history' => [
            'label' => 'Reimporta la cronologia',
            'heading' => 'Vuoi reimportare la cronologia dell\'account?',
            'description' => 'La posta e gli eventi già sincronizzati restano in Relaticle. Creeremo le persone e le aziende mancanti secondo l\'impostazione attuale di creazione dei record dello spazio di lavoro e importeremo i messaggi non ancora salvati. Con una casella di posta grande può volerci un po\'.',
        ],
        'retry_failed_import' => [
            'label' => 'Riprova',
        ],
    ],
    'settings' => [
        'sync_inbox' => [
            'label' => 'Sincronizza posta in arrivo',
            'helper_text' => 'Porta in Relaticle le email che ricevi.',
        ],
        'sync_sent' => [
            'label' => 'Sincronizza posta inviata',
            'helper_text' => 'Porta in Relaticle le email che invii da questo account.',
        ],
        'hourly_send_limit' => [
            'label' => 'Limite di invio orario',
            'placeholder' => 'Predefinito: :default',
            'helper_text' => 'Lascia vuoto per usare il valore predefinito dello spazio di lavoro.',
        ],
        'daily_send_limit' => [
            'label' => 'Limite di invio giornaliero',
            'placeholder' => 'Predefinito: :default',
            'helper_text' => 'Lascia vuoto per usare il valore predefinito dello spazio di lavoro.',
        ],
        'modal_heading' => 'Impostazioni dell\'account',
        'submit_label' => 'Salva',
    ],
    'notifications' => [
        'connected' => [
            'title' => 'Account collegato.',
            'body' => 'Email e riunioni compariranno man mano che procede l\'importazione.',
        ],
        'cancelled' => [
            'title' => 'Non è stato collegato nulla. Puoi collegare una casella di posta in qualsiasi momento.',
        ],
        'limit_reached' => [
            'title' => '{1}Limite di caselle di posta raggiunto. Questo spazio di lavoro può collegare 1 casella di posta. Aggiorna il piano per collegarne altre.|[2,*]Limite di caselle di posta raggiunto. Questo spazio di lavoro può collegare :count caselle di posta. Aggiorna il piano per collegarne altre.',
            'trial' => 'Limite di account della prova gratuita raggiunto. Aggiorna il piano ora per sincronizzare altri account.',
            'upgrade' => 'Aggiorna piano',
        ],
        'calendar_sync_queued' => [
            'title' => 'Sincronizzazione del calendario avviata.',
            'body' => 'Le tue riunioni si aggiorneranno in questa pagina al termine della sincronizzazione.',
        ],
        'disconnected' => [
            'title' => 'Account disconnesso.',
            'body' => 'L\'account e le sue firme sono stati rimossi.',
        ],
        'default_set' => [
            'title' => 'Account predefinito aggiornato.',
            'body' => ':email è ora il tuo account di invio predefinito.',
        ],
        'reimport_queued' => [
            'title' => 'Importazione della cronologia in coda.',
            'body' => 'Persone e aziende compariranno man mano che procede l\'importazione. Puoi continuare a usare Relaticle.',
        ],
        'sync_retry_queued' => [
            'title' => 'Nuovo tentativo di sincronizzazione in coda.',
            'body' => 'Stiamo recuperando ciò che non è stato possibile salvare. Questa pagina si aggiorna al termine.',
        ],
        'retry_failed_import_queued' => [
            'title' => 'Nuovo tentativo in coda.',
            'body' => 'Stiamo riprovando i messaggi che non è stato possibile importare. Questa pagina si aggiorna al termine.',
        ],
        'retry_failed_import_unavailable' => [
            'title' => 'Nuovo tentativo non disponibile',
            'body' => 'Non ci sono importazioni non riuscite da riprovare per questa importazione.',
        ],
    ],
    'default_badge' => 'Predefinito',
    'synced_at' => 'Sincronizzato :time',
    'in_sync' => 'Sincronizzato',
    'sync_error' => [
        'badge' => 'Problema di sincronizzazione',
        'heading' => 'Non è stato possibile sincronizzare alcuni elementi',
        'reasons' => [
            'google_mail_disabled' => 'Gmail non è abilitato per questo account Google Workspace. Chiedi al tuo amministratore Google di attivarlo, poi ricollega l\'account.',
            'microsoft_mailbox_not_enabled' => 'Questo account Microsoft non ha una casella di posta che Relaticle possa leggere. Collega invece l\'account che contiene la tua casella di posta Outlook.',
        ],
    ],
    'importing' => 'Sincronizzazione in corso',
    'importing_percent' => ':percent%',
    'importing_count' => '{1}:count email|[2,*]:count email',
    'statuses' => [
        'active' => 'Attivo',
        'error' => 'Problema di sincronizzazione',
        'disconnected' => 'Disconnesso',
        'reauth_required' => 'Da ricollegare',
    ],
    'history_import' => [
        'processed' => ':processed di :total elaborati',
        'successful_jobs' => ':count importati correttamente',
    ],
    'history_import_failure' => [
        'max_attempts' => 'Non è stato possibile salvare questo messaggio dopo diversi tentativi. Usa Riprova qui sopra. Se continua a non riuscire, attendi qualche minuto e riprova.',
    ],
    'capabilities' => [
        'email' => 'Email',
        'calendar' => 'Calendario',
    ],
    'not_connected' => [
        'inbox' => [
            'heading' => 'Invia email da Relaticle',
            'description' => 'Collega il tuo account email per leggere e rispondere senza uscire da Relaticle. Avrai anche invii massivi, modelli e allegati.',
        ],
        'record' => [
            'heading' => 'Tieni le email collegate al record',
            'description' => 'Collega il tuo account email per vedere ogni conversazione con questo record e rispondere con un clic.',
        ],
        'meetings' => [
            'heading' => 'Visualizza le tue riunioni in Relaticle',
            'description' => 'Collega il tuo account per seguire le riunioni accanto ai record del CRM.',
        ],
    ],
];
