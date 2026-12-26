<?php

declare(strict_types=1);

return [
    'title' => 'Nuova email',
    'title_mass_send' => 'Nuovo invio massivo',
    'opening' => 'Apertura dell\'editor…',
    'draft' => 'Bozza',
    'quoted' => [
        'hidden' => 'Il messaggio originale non è condiviso con te.',
    ],
    'fields' => [
        'from' => 'Da',
        'to' => 'A',
        'cc' => 'Cc',
        'bcc' => 'Ccn',
        'subject' => 'Oggetto',
        'message' => 'Messaggio',
        'signature_none' => 'Nessuna firma',
        'signature_name' => 'Nome della firma',
        'signature_content' => 'Firma',
        'signature_default' => 'Usa come firma predefinita',
        'template_none' => 'Ancora nessun modello',
        'subject_placeholder' => 'Aggiungi un oggetto',
        'body_placeholder' => 'Scrivi il tuo messaggio…',
        'company_team' => 'Team dell\'azienda',
        'company_team_people' => '{1}1 persona|[2,*]:count persone',
    ],
    'toolbar' => [
        'paragraph' => 'Paragrafo',
        'alignment' => 'Allineamento',
        'lists' => 'Elenchi',
    ],
    'mass_send' => [
        'summary' => '{0}Ancora nessun destinatario|{1}Invio a 1 destinatario|[2,*]Invio di un\'email separata a ciascuno dei :count destinatari',
        'recipients' => '{1}1 destinatario|[2,*]:count destinatari',
        'toggle' => 'Invio massivo',
        'send_button' => 'Invia email (:count)',
        'add_recipients' => 'Aggiungi destinatari',
        'outbox_hint' => 'I tempi di consegna dipendono dagli elementi presenti nella tua posta in uscita.',
        'view_outbox' => 'Visualizza posta in uscita',
        'no_recipients' => 'Aggiungi almeno un destinatario prima dell\'invio.',
    ],
    'actions' => [
        'send' => 'Invia email',
        'attach' => 'Allega file',
        'signature' => 'Firma',
        'template' => 'Usa modello',
        'formatting' => 'Formattazione del testo',
        'create_signature' => 'Nuova firma',
        'create_template' => 'Salva come modello',
        'variable' => 'Inserisci variabile',
        'remove_recipient' => 'Rimuovi',
        'download_attachment' => 'Scarica allegato',
        'remove_attachment' => 'Rimuovi allegato',
        'uploading' => 'Caricamento…',
        'expand' => 'Schermo intero',
        'shrink' => 'Esci da schermo intero',
        'minimize' => 'Riduci a icona',
        'restore' => 'Ripristina',
        'close' => 'Chiudi',
        'discard' => 'Elimina bozza',
        'grant_send' => [
            'label' => 'Concedi l\'autorizzazione',
        ],
    ],
    'grant_send' => [
        'heading' => 'Relaticle non può ancora inviare da :email.',
        'heading_generic' => 'Relaticle non può ancora inviare da questo account.',
        'description' => 'Concedi l\'autorizzazione all\'invio per risolvere il problema.',
    ],
    'notifications' => [
        'mass_queued' => [
            'title' => 'Invio massivo in coda',
            'body' => '{1}Invio a 1 destinatario.|[2,*]Invio a :count destinatari.',
        ],
        'queued' => [
            'title' => 'Email in coda per l\'invio',
        ],
        'outbox_full' => [
            'title' => 'Impossibile mettere in coda l\'email',
        ],
        'signature_created' => [
            'title' => 'Firma creata',
        ],
        'template_created' => [
            'title' => 'Modello salvato',
        ],
        'attachment_too_large' => [
            'title' => 'Alcuni file erano troppo grandi',
            'body' => 'Non allegati: :files. Ogni file deve essere inferiore a :max e il totale degli allegati inferiore a :total.',
        ],
        'attachment_empty' => [
            'title' => 'Alcuni file erano vuoti',
            'body' => 'Non allegati: :files. Un file vuoto non ha nulla da inviare.',
        ],
        'attachment_type_not_allowed' => [
            'title' => 'Non è stato possibile allegare alcuni file',
            'body' => 'Non allegati: :files. Allega un file PDF, Office o OpenDocument, un CSV, un file di testo, un invito di calendario, un\'immagine o un file zip.',
        ],
        'attachment_too_large_for_provider' => 'Ogni file deve essere inferiore a :max e il totale degli allegati inferiore a :total dopo la codifica.',
        'attachment_unavailable' => [
            'title' => 'Non è stato possibile includere alcuni allegati',
            'body' => 'Non allegati: :files. Scaricali dall\'email originale e aggiungili qui se ti servono ancora.',
        ],
        'send_attachment_unavailable' => [
            'title' => 'Impossibile includere alcuni allegati',
            'body' => 'L\'email non è stata inviata. Non è stato possibile scaricare questi file: :files. Rimuovili o riprova a inviarla.',
        ],
        'draft_account_disconnected' => [
            'title' => 'L\'account originale non è più connesso',
            'body' => 'L\'account da cui è stata scritta questa bozza non è più connesso, quindi è stata spostata sul tuo account predefinito. Controlla il mittente prima di inviarla.',
        ],
        'draft_saved' => [
            'title' => 'Bozza salvata',
        ],
    ],
    'linked' => [
        'title' => 'Questa email appartiene a una sequenza',
        'body' => 'Viene rivista, approvata e rimossa nella sua esecuzione della sequenza. Ferma o metti in pausa lì l\'esecuzione per ritirarla.',
        'open' => 'Apri l\'esecuzione della sequenza',
        'refused' => 'Questa bozza appartiene a una sequenza. Viene rivista, approvata e rimossa nella sua esecuzione della sequenza, non qui: :url',
    ],
    'validation' => [
        'body_required' => 'Scrivi un messaggio prima dell\'invio.',
    ],
];
