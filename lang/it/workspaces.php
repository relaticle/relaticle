<?php

declare(strict_types=1);

return [
    'form' => [
        'workspace_name' => [
            'label' => 'Nome dello spazio di lavoro',
        ],
        'workspace_slug' => [
            'label' => 'Slug dello spazio di lavoro',
            'helper_text' => 'Solo lettere minuscole, numeri e trattini.',
        ],
        'emails' => [
            'label' => 'Indirizzi email',
            'placeholder' => 'name@company.com, teammate@company.com',
            'helper' => 'Separa più indirizzi con una virgola, uno spazio o un a capo.',
        ],
        'invite_as' => [
            'label' => 'Invita come',
        ],
        'role' => [
            'label' => 'Ruolo',
        ],
        'workspace_logo' => [
            'label' => 'Logo dello spazio di lavoro',
        ],
        'web_search' => [
            'label' => 'Consenti a :assistant di cercare sul web',
            'helper_text' => 'Le ricerche vengono inviate alla ricerca web del fornitore di IA.',
            'unavailable' => 'Nessun modello di questa installazione può cercare sul web.',
        ],
    ],
    'sections' => [
        'update_workspace_name' => [
            'title' => 'Nome dello spazio di lavoro',
            'description' => 'Il nome dello spazio di lavoro e le informazioni sul proprietario.',
            'read_only' => 'Solo il proprietario dello spazio di lavoro può cambiare il nome e l\'URL.',
        ],
        'update_workspace_logo' => [
            'title' => 'Logo dello spazio di lavoro',
            'description' => 'Il tuo logo compare nel selettore degli spazi di lavoro, negli inviti e nella pagina dell\'invito.',
            'read_only' => 'Solo il proprietario dello spazio di lavoro può cambiare il logo.',
        ],
        'assistant' => [
            'description' => 'Scegli cosa può fare :assistant, l\'assistente IA integrato, per i membri di questo spazio di lavoro.',
        ],
        'invite_people' => [
            'description' => 'Ogni persona riceve un\'email con un link per entrare in :workspace.',
        ],
        'add_workspace_member' => [
            'title' => 'Invita persone',
            'description' => 'Invita persone via email. Ognuna riceve il proprio invito.',
        ],
        'workspace_members' => [
            'title' => 'Membri',
            'description' => 'Tutti coloro che hanno accesso a questo spazio di lavoro, comprese le persone che non hanno ancora accettato.',
        ],
        'delete_workspace' => [
            'title' => 'Elimina spazio di lavoro',
            'description' => 'Programma l\'eliminazione di questo spazio di lavoro.',
            'notice' => 'Eliminando questo spazio di lavoro ne programmi la rimozione definitiva dopo un periodo di tolleranza di :days giorni. Puoi annullare l\'eliminazione in qualsiasi momento prima di allora. Trascorso il periodo di tolleranza, tutte le risorse e i dati verranno eliminati definitivamente.',
            'scheduled_notice' => 'L\'eliminazione di questo spazio di lavoro è programmata per il :date.',
        ],
        'leave_workspace' => [
            'title' => 'Abbandona lo spazio di lavoro',
            'description' => 'Perdi l\'accesso a questo spazio di lavoro finché qualcuno non ti invita di nuovo.',
        ],
    ],
    'actions' => [
        'save' => 'Salva',
        'invite_people' => 'Invita membri nello spazio di lavoro',
        'send_invitations' => 'Invia inviti',
        'close' => 'Chiudi',
        'update_workspace_role' => 'Cambia ruolo',
        'compare_roles' => 'Confronta i ruoli',
        'compare_roles_help_link' => 'Leggi il dettaglio completo',
        'remove_workspace_member' => 'Rimuovi',
        'leave_workspace' => 'Abbandona',
        'leave_this_workspace' => 'Abbandona lo spazio di lavoro',
        'resend_workspace_invitation' => 'Invia di nuovo',
        'revoke_workspace_invitation' => 'Revoca',
        'delete_workspace' => 'Elimina spazio di lavoro',
        'cancel_deletion' => 'Annulla eliminazione',
    ],
    'notifications' => [
        'workspace_deletion_cancelled' => [
            'success' => 'Eliminazione dello spazio di lavoro annullata',
        ],
        'workspace_deletion_scheduled' => [
            'success' => 'Eliminazione dello spazio di lavoro programmata per il :date',
        ],
        'workspace_invitation_sent' => [
            'success' => 'Invito inviato.',
            'success_many' => ':count inviti inviati.',
        ],
        'workspace_invitation_revoked' => [
            'success' => 'Invito revocato.',
        ],
        'workspace_member_removed' => [
            'success' => 'Hai rimosso questo membro.',
        ],
        'leave_workspace' => [
            'success' => 'Hai abbandonato lo spazio di lavoro.',
        ],
        'permission_denied' => [
            'cannot_promote_to_admin' => 'Solo il proprietario dello spazio di lavoro può concedere o revocare l\'accesso da amministratore.',
            'cannot_remove_workspace_member' => 'Non hai l\'autorizzazione per rimuovere questo membro.',
            'cannot_delete_workspace' => 'Non hai l\'autorizzazione per eliminare questo spazio di lavoro.',
            'cannot_cancel_workspace_deletion' => 'Non hai l\'autorizzazione per annullare l\'eliminazione di questo spazio di lavoro.',
        ],
        'role_updated' => [
            'success' => 'Ruolo aggiornato.',
        ],
        'resend_throttled' => 'Attendi :seconds secondi prima di inviare di nuovo.',
        'some_invites_failed' => [
            'title' => 'Alcuni inviti non sono stati inviati',
            'not_sent_limit' => 'non inviato, è stato raggiunto il limite di inviti',
        ],
        'invite_rate_limited' => [
            'title' => 'Troppi inviti inviati',
            'body' => 'Attendi :time prima di inviare altri inviti.',
        ],
    ],
    'validation' => [
        'slug_too_short' => 'Il campo :attribute deve contenere almeno 3 caratteri.',
        'slug_format' => 'Il campo :attribute può contenere solo lettere minuscole, numeri e trattini.',
        'slug_reserved' => 'Il valore di :attribute è riservato e non può essere usato.',
        'email_already_invited' => 'Questo utente è già stato invitato nello spazio di lavoro.',
        'email_already_member' => 'Questo utente fa già parte dello spazio di lavoro.',
        'only_owner_promotes_admins' => 'Solo il proprietario dello spazio di lavoro può assegnare il ruolo di amministratore.',
        'no_valid_emails' => 'Inserisci almeno un indirizzo email.',
        'too_many_invites' => 'Puoi invitare fino a :max persone alla volta.',
        'managed_plan_before_deleting' => 'Questo spazio di lavoro ha un piano fatturato da Relaticle. Contattaci per chiudere il piano prima di eliminare lo spazio di lavoro.',
        'managed_plan_before_deleting_account' => 'Questi spazi di lavoro hanno un piano fatturato da Relaticle: :workspaces. Contattaci per chiudere il piano prima di eliminare il tuo account.',
        'remove_members_before_deleting' => 'Rimuovi tutti i membri da questi spazi di lavoro, o elimina gli spazi di lavoro, prima di eliminare il tuo account: :workspaces',
        'workspace_scheduled_for_deletion' => 'L\'eliminazione di questo spazio di lavoro è programmata. Annulla l\'eliminazione per invitare persone.',
        'link_in_name' => 'Questo invito non può essere inviato perché il nome dello spazio di lavoro o di chi invita contiene un link web. Rimuovi il link e riprova.',
    ],
    'modals' => [
        'update_workspace_role' => [
            'description' => ':name (:email)',
        ],
        'leave_workspace' => [
            'notice' => 'Vuoi davvero abbandonare questo spazio di lavoro?',
            'mailbox_notice' => 'Perdi l\'accesso a questo spazio di lavoro. Le caselle di posta che hai collegato qui vengono scollegate e le loro email vengono nascoste al tuo team.',
        ],
        'remove_workspace_member' => [
            'mailbox_notice' => ':name perde l\'accesso a questo spazio di lavoro. Le caselle di posta che ha collegato qui vengono scollegate e le loro email vengono nascoste a tutti.',
        ],
        'delete_workspace' => [
            'notice' => 'L\'eliminazione dello spazio di lavoro verrà programmata. Avrai :days giorni per annullarla prima che tutti i dati vengano eliminati definitivamente.',
        ],
        'cancel_deletion' => [
            'heading' => 'Annullare l\'eliminazione dello spazio di lavoro?',
            'notice' => 'Lo spazio di lavoro e tutti i suoi dati verranno conservati.',
        ],
    ],
    'edit_workspace' => 'Impostazioni dello spazio di lavoro',
    'custom_attribute_types' => [
        'domain' => 'Dominio',
    ],
    'tabs' => [
        'general' => 'Generale',
        'members' => 'Membri',
        'custom_attributes' => 'Attributi personalizzati',
        'email' => 'Email e calendario',
        'import_history' => 'Cronologia importazioni',
        'activity' => 'Cronologia',
        'billing' => 'Fatturazione',
    ],
    'activity' => [
        'system' => 'Sistema',
        'former_member' => 'Ex membro',
        'search_placeholder' => 'Cerca per nome del record',
        'record_destroyed' => 'Questo record è stato eliminato definitivamente.',
        'yes' => 'Sì',
        'no' => 'No',
        'outcome' => [
            'created' => 'ha creato :subject',
            'deleted' => 'ha eliminato :subject',
            'restored' => 'ha ripristinato :subject',
            'other' => 'ha modificato :subject',
        ],
        'subjects' => [
            'company' => 'un\'azienda',
            'people' => 'una persona',
            'opportunity' => 'un\'opportunità',
            'task' => 'un\'attività',
            'note' => 'una nota',
        ],
        'columns' => [
            'created_at' => 'Quando',
            'causer' => 'Chi',
            'source' => 'Origine',
            'event' => 'Azione',
            'subject_type' => 'Tipo',
            'record' => 'Record',
            'changes' => 'Modifiche',
        ],
        'filters' => [
            'event' => 'Azione',
            'subject_type' => 'Tipo',
            'causer' => 'Chi',
            'source' => 'Origine',
            'from' => 'Dal',
            'until' => 'Al',
        ],
        'events' => [
            'created' => 'Creazione',
            'updated' => 'Modifica',
            'deleted' => 'Eliminazione',
            'restored' => 'Ripristino',
            'imported' => 'Importazione',
            'import_failed' => 'Importazione non riuscita',
        ],
        'types' => [
            'company' => 'Azienda',
            'people' => 'Persona',
            'opportunity' => 'Opportunità',
            'task' => 'Attività',
            'note' => 'Nota',
            'custom_attribute' => 'Attributo personalizzato',
            'custom_attribute_option' => 'Opzione dell\'attributo personalizzato',
            'import' => 'Importazione',
        ],
        'import_counts' => [
            'created' => ':count creati',
            'updated' => ':count aggiornati',
            'skipped' => ':count ignorati',
            'failed' => ':count non riusciti',
        ],
        'via_import' => 'Tramite l\'importazione :file',
        'via_source' => 'Tramite :source',
        'empty' => [
            'heading' => 'La cronologia è ancora vuota',
            'description' => 'Le modifiche che i tuoi membri apportano ai record compariranno qui.',
        ],
        'changes_modal' => [
            'trigger' => 'Visualizza tutte le modifiche',
            'trigger_full' => 'Visualizza la modifica completa',
            'close' => 'Chiudi',
        ],
        'full_change' => [
            'show' => 'Mostra testo completo',
            'hide' => 'Nascondi testo completo',
            'before' => 'Prima',
            'after' => 'Dopo',
        ],
        'no_results' => [
            'heading' => 'Nessun risultato con questi filtri',
            'description' => 'Prova un altro termine di ricerca o amplia l\'intervallo di date.',
            'action' => 'Rimuovi filtri',
        ],
    ],
    'roles' => [
        'unknown' => 'Sconosciuto',
        'owner' => [
            'label' => 'Proprietario',
            'plural' => 'proprietari',
        ],
        'admin' => [
            'label' => 'Amministratore',
            'plural' => 'amministratori',
            'description' => 'Gestisce membri, attributi personalizzati e impostazioni email. Può eliminare definitivamente i record',
        ],
        'member' => [
            'label' => 'Membro',
            'plural' => 'membri',
            'description' => 'Crea e modifica i record e può eliminarli spostandoli nel cestino',
        ],
        'viewer' => [
            'label' => 'Visualizzatore',
            'plural' => 'visualizzatori',
            'description' => 'Vede tutto e non modifica nulla',
        ],
    ],
    'capabilities' => [
        'records' => [
            'view' => [
                'label' => 'Visualizzare i record',
            ],
            'create' => [
                'label' => 'Creare record',
            ],
            'update' => [
                'label' => 'Aggiornare i record',
            ],
            'delete' => [
                'label' => 'Eliminare e ripristinare i record',
            ],
            'force_delete' => [
                'label' => 'Eliminare definitivamente i record',
            ],
        ],
        'data' => [
            'import' => [
                'label' => 'Importare dati',
            ],
            'export' => [
                'label' => 'Esportare dati',
            ],
        ],
        'members' => [
            'manage' => [
                'label' => 'Invitare e rimuovere membri e cambiarne il ruolo',
            ],
            'promote_admin' => [
                'label' => 'Promuovere qualcuno ad amministratore',
            ],
        ],
        'fields' => [
            'manage' => [
                'label' => 'Gestire gli attributi personalizzati',
            ],
        ],
        'billing' => [
            'manage' => [
                'label' => 'Gestire la fatturazione',
            ],
        ],
        'workspace' => [
            'manage' => [
                'label' => 'Rinominare o eliminare lo spazio di lavoro',
            ],
        ],
        'email' => [
            'manage' => [
                'label' => 'Gestire le impostazioni email dello spazio di lavoro',
            ],
            'agent_send' => [
                'label' => 'Inviare email tramite un assistente IA',
            ],
        ],
        'activity' => [
            'view' => [
                'label' => 'Visualizzare la cronologia',
            ],
        ],
    ],
    'role_matrix' => [
        'capability_column' => 'Funzionalità',
        'granted' => 'Incluso',
        'not_granted' => 'Non incluso',
        'opens_in_new_tab' => '(si apre in una nuova scheda)',
    ],
    'table' => [
        'user' => 'Utente',
        'role' => 'Ruolo',
        'status' => 'Stato',
        'search_placeholder' => 'Cerca per nome o email',
        'invite_pending' => 'Invito in attesa',
        'invite_expired' => 'Invito scaduto',
        'expires_in' => 'Scade tra :time',
        'expired_ago' => 'Scaduto :time fa',
        'expired' => 'Scaduto',
        'no_results' => [
            'heading' => 'Nessuno corrisponde alla ricerca',
            'description' => 'Prova con una parte del nome o con l\'indirizzo email che hai invitato.',
        ],
    ],
    'invitation' => [
        'joining_as' => 'Entri come',
        'members' => '{1} 1 persona è già in questo spazio di lavoro|[2,*] :count persone sono già in questo spazio di lavoro',
    ],
    'deletion_banner' => [
        'message' => 'Questo spazio di lavoro verrà eliminato definitivamente il :date.',
    ],
    'pending_for_user' => [
        'decline' => 'Rifiuta',
        'declined' => 'Invito rifiutato.',
    ],
    'accept' => [
        'joined' => 'Ora fai parte di :workspace.',
        'already_member' => 'Fai già parte di :workspace.',
        'no_longer_valid' => 'Questo invito non è più valido. Potrebbe essere stato revocato o essere scaduto.',
        'email_unverified' => 'Verifica il tuo indirizzo email prima di entrare in uno spazio di lavoro.',
        'account_deleting' => 'Non puoi accettare inviti mentre l\'eliminazione del tuo account è programmata.',
        'workspace_deleting' => 'Questo spazio di lavoro sta per essere eliminato e non accetta nuovi membri.',
        'deleting' => [
            'heading' => ':workspace non accetta nuovi membri',
            'body' => 'Questo spazio di lavoro sta per essere eliminato. Chiedi alla persona che ti ha invitato di annullare l\'eliminazione, poi apri di nuovo l\'invito.',
            'action' => 'Vai al mio spazio di lavoro',
        ],
        'ready' => [
            'heading' => 'Entra in :workspace',
            'body_with_inviter' => ':inviter ti ha invitato a entrare in :workspace con il ruolo :role.',
            'body' => 'Hai ricevuto un invito a entrare in :workspace con il ruolo :role.',
            'action' => 'Entra in :workspace',
            'decline' => 'Non ora',
        ],
        'wrong_account' => [
            'heading' => 'Questo invito è per un altro account',
            'body' => 'Questo invito è stato inviato a :invited, ma hai effettuato l\'accesso come :current.',
            'switch' => 'Esci e cambia account',
            'stay' => 'Vai al mio spazio di lavoro',
        ],
        'expired' => [
            'heading' => 'Invito non più valido',
            'body' => 'Questo invito è scaduto, è già stato usato o è stato sostituito da uno più recente.',
            'action' => 'Vai al mio spazio di lavoro',
        ],
    ],
];
