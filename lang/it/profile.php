<?php

declare(strict_types=1);

return [
    'form' => [
        'name' => [
            'label' => 'Nome',
        ],
        'email' => [
            'label' => 'Email',
        ],
        'profile_photo' => [
            'label' => 'Foto',
        ],
        'timezone' => [
            'label' => 'Fuso orario',
            'helper_text' => 'Le date e gli orari in tutta l\'app vengono mostrati in questo fuso orario.',
            'placeholder' => 'Seleziona un fuso orario',
        ],
        'locale' => [
            'label' => 'Lingua',
            'helper_text' => 'L\'app, le email e le notifiche usano questa lingua.',
            'placeholder' => 'Seleziona una lingua',
        ],
        'current_password' => [
            'label' => 'Password attuale',
        ],
        'new_password' => [
            'label' => 'Nuova password',
        ],
        'confirm_password' => [
            'label' => 'Conferma password',
        ],
        'password' => [
            'label' => 'Password',
            'throttled' => 'Troppi tentativi. Riprova tra :seconds secondi.',
        ],
    ],
    'sections' => [
        'update_profile_information' => [
            'title' => 'Informazioni del profilo',
            'description' => 'Aggiorna le informazioni del profilo e l\'indirizzo email del tuo account.',
        ],
        'update_password' => [
            'title' => 'Aggiorna password',
            'description' => 'Assicurati che il tuo account usi una password lunga e casuale per restare al sicuro.',
        ],
        'set_password' => [
            'title' => 'Imposta password',
            'description' => 'Aggiungi una password al tuo account per poter accedere anche con email e password.',
        ],
        'browser_sessions' => [
            'title' => 'Sessioni del browser',
            'description' => 'Gestisci le sessioni attive su altri browser e dispositivi ed esci da esse.',
            'notice' => 'Se necessario, puoi uscire da tutte le altre sessioni del browser su tutti i tuoi dispositivi. Alcune delle sessioni recenti sono elencate qui sotto, ma l\'elenco potrebbe non essere completo. Se pensi che il tuo account sia stato compromesso, aggiorna anche la password.',
            'labels' => [
                'current_device' => 'Questo dispositivo',
                'last_active' => 'Ultimo utilizzo',
                'unknown_device' => 'Sconosciuto',
            ],
        ],
        'delete_account' => [
            'title' => 'Elimina account',
            'description' => 'Elimina definitivamente il tuo account dopo un periodo di tolleranza di :days giorni.',
            'notice' => 'Il tuo profilo e il tuo account Relaticle verranno eliminati definitivamente dopo :days giorni. Verranno eliminati anche gli spazi di lavoro di cui fai parte solo tu, compresi i loro dati CRM. I record negli spazi di lavoro condivisi resteranno, senza il tuo profilo. Accedi prima della data di eliminazione per annullarla.',
            'confirm_email_label' => 'Digita l\'email del tuo account per confermare',
            'confirm_email_mismatch' => 'Non corrisponde all\'email del tuo account.',
        ],
        'mfa' => [
            'title' => 'Autenticazione a due fattori',
            'description' => 'Richiedi un codice dell\'app di autenticazione quando accedi senza passkey.',
            'status_enabled' => 'L\'autenticazione a due fattori è attiva.',
            'status_disabled' => 'L\'autenticazione a due fattori è disattivata. Attivala per proteggere il tuo account nel caso in cui la password venga rubata.',
            'enable' => 'Attiva',
            'disable' => 'Disattiva',
            'identity_description' => 'Conferma la tua identità prima di configurare l\'app di autenticazione.',
            'continue' => 'Continua',
            'setup_heading' => 'Configura l\'app di autenticazione',
            'verify' => 'Verifica e attiva',
            'recovery_save_heading' => 'Salva i codici di recupero',
            'recovery_saved' => 'Ho salvato i miei codici di recupero',
            'enable_heading' => 'Attiva l\'autenticazione a due fattori',
            'enable_description' => 'Scansiona il codice con l\'app di autenticazione, poi inserisci il codice di sei cifre che mostra.',
            'disable_heading' => 'Disattiva l\'autenticazione a due fattori',
            'disable_description' => 'Non ti verrà più chiesto un codice quando accedi.',
            'scan_hint' => 'Scansionalo con l\'app di autenticazione.',
            'manual_hint' => 'Non riesci a scansionarlo? Inserisci invece questa chiave:',
            'code_label' => 'Codice di sei cifre',
            'code_invalid' => 'Il codice non è corretto. Controlla l\'app di autenticazione e riprova.',
            'confirm' => 'Conferma',
            'enabled_notification' => 'L\'autenticazione a due fattori è attiva.',
            'disabled_notification' => 'L\'autenticazione a due fattori è disattivata.',
            'recovery_title' => 'Codici di recupero',
            'recovery_description' => 'Conservali in un posto sicuro. Ognuno ti permette di accedere una volta se perdi l\'app di autenticazione.',
            'recovery_show' => 'Mostra i codici di recupero',
            'recovery_regenerate' => 'Genera nuovi codici',
            'recovery_regenerated' => 'Nuovi codici di recupero generati. Quelli vecchi non funzionano più.',
            'recovery_heading' => 'I tuoi codici di recupero',
            'copy' => 'Copia',
            'copied' => 'Copiato',
            'copy_key' => 'Copia la chiave di configurazione',
            'copy_codes' => 'Copia tutti i codici',
        ],
        'passkeys' => [
            'title' => 'Passkey',
            'description' => 'Gestisci le passkey per accedere senza password.',
            'unsupported' => 'Le passkey non sono supportate in questo browser.',
            'empty' => 'Nessuna passkey. Aggiungine una per accedere senza password.',
            'added' => 'Aggiunta :time',
            'last_used' => 'Usata l\'ultima volta :time',
            'add_passkey' => 'Aggiungi passkey',
            'add_description' => 'Registra una nuova passkey per questo dispositivo per accedere senza password.',
            'name_label' => 'Nome della passkey',
            'name_placeholder' => 'es. MacBook Pro, iPhone',
            'default_name' => 'Passkey',
            'rename' => 'Rinomina',
            'save' => 'Salva',
            'use_password' => 'Usa invece la password',
            'method_hint' => 'Confermerai con Face ID, Touch ID o la tua passkey.',
            'confirmed' => 'Confermato',
            'register' => 'Registra passkey',
            'registering' => 'Registrazione in corso...',
            'waiting' => 'In attesa della passkey…',
            'cancel' => 'Annulla',
            'remove' => 'Rimuovi',
            'remove_confirm_title' => 'Rimuovi passkey',
            'remove_confirm' => 'Non potrai più usarla per accedere.',
        ],
        'sign_in_accounts' => [
            'title' => 'Account di accesso',
            'description' => 'Account Google e Microsoft che aprono il tuo account Relaticle.',
            'empty' => 'Nessun account di accesso. Aggiungine uno per accedere senza password.',
            'added' => 'Aggiunto :time',
            'address_unknown' => 'L\'indirizzo comparirà al prossimo accesso con questo account',
            'connect' => 'Aggiungi accesso con :provider',
            'connect_description' => 'Confermiamo la tua identità, poi apriamo :provider per farti scegliere l\'account.',
            'continue' => 'Continua',
            'disconnect' => 'Scollega',
            'disconnect_account' => 'Scollega :account',
            'disconnect_heading' => 'Scollegare questo account?',
            'disconnect_description' => 'Non potrai più accedere a Relaticle con :account.',
            'only_method' => 'Il tuo unico metodo di accesso',
        ],
    ],
    'actions' => [
        'save' => 'Salva',
        'remove_photo' => 'Rimuovi foto',
        'delete_account' => 'Elimina account',
        'log_out_other_browsers' => 'Esci dalle altre sessioni del browser',
    ],
    'notifications' => [
        'account_deletion_cancelled' => 'Eliminazione dell\'account annullata',
        'save' => [
            'success' => 'Salvato.',
        ],
        'photo_removed' => 'Foto del profilo rimossa.',
        'photo_remove_failed' => 'Impossibile rimuovere la foto del profilo. Riprova.',
        'logged_out_other_sessions' => [
            'success' => 'Disconnessione da tutte le altre sessioni del browser completata.',
            'remembered_only' => 'Gli altri dispositivi vengono disconnessi dopo :minutes minuti di inattività. Un dispositivo con Relaticle aperto resta connesso. Cambia la password per disconnetterlo subito.',
        ],
        'delete_account_blocked' => [
            'title' => 'Eliminazione dell\'account bloccata',
        ],
        'sign_in_account_disconnected' => 'Account scollegato.',
        'passkey_removed' => [
            'success' => 'Passkey rimossa.',
        ],
        'passkey_renamed' => [
            'success' => 'Passkey rinominata.',
        ],
        'passkey_registration_failed' => [
            'title' => 'Impossibile aggiungere la passkey. Riprova.',
        ],
        'passkey_confirmation_failed' => [
            'title' => 'Verifica della passkey non riuscita. Riprova.',
        ],
        'identity_confirmation_failed' => [
            'title' => 'Conferma dell\'identità non riuscita. Riprova.',
        ],
    ],
    'modals' => [
        'delete_account' => [
            'notice' => 'Il tuo profilo e il tuo account Relaticle verranno eliminati dopo :days giorni. Verranno eliminati anche gli spazi di lavoro di cui fai parte solo tu. I record degli spazi di lavoro condivisi resteranno. Accedi prima della data di eliminazione per annullarla.',
        ],
        'log_out_other_browsers' => [
            'title' => 'Esci dalle altre sessioni del browser',
            'description' => 'Uscirai da tutti gli altri tuoi dispositivi.',
        ],
    ],
    'security' => 'Sicurezza',
    'scheduled_deletion_interstitial' => [
        'heading' => 'L\'eliminazione del tuo account è programmata',
        'details' => [
            'account' => 'Il tuo profilo e il tuo account Relaticle verranno eliminati definitivamente.',
            'deletion_date' => 'Data di eliminazione:',
            'workspaces' => 'Verrà eliminato anche :count spazio di lavoro di cui fai parte solo tu, con i suoi dati CRM.|Verranno eliminati anche :count spazi di lavoro di cui fai parte solo tu, con i loro dati CRM.',
            'shared_records' => 'I record negli spazi di lavoro condivisi resteranno, senza il tuo profilo.',
        ],
        'help' => 'Hai cambiato idea? Mantieni il tuo account per annullare l\'eliminazione e ripristinare l\'accesso.',
        'actions' => [
            'cancel_deletion' => [
                'label' => 'Mantieni il mio account',
                'modal_heading' => 'Vuoi mantenere il tuo account?',
                'modal_description' => 'L\'eliminazione programmata verrà annullata. Riavrai accesso al tuo account e ai tuoi spazi di lavoro.',
                'modal_submit_label' => 'Sì, mantieni il mio account',
            ],
            'logout' => [
                'label' => 'Esci',
            ],
        ],
    ],
];
