<?php

declare(strict_types=1);

return [
    'activation' => [
        'heading' => 'Per iniziare',
        'progress' => ':completed/:total passaggi completati',
        'dismiss' => 'Chiudi',
        'collapse' => 'Comprimi la checklist',
        'more_actions' => 'Altre azioni',
        'encouragement' => 'Si parte!',
        'invite_members' => 'Invita i colleghi',
        'sample_data' => 'Questo spazio di lavoro contiene già alcuni record di esempio, così puoi dare un\'occhiata. Tutto ciò che aggiungi resta accanto a loro.',
        'remove_sample_data' => 'Rimuovi i dati di esempio',
        'remove_sample_data_confirm' => 'Eliminare tutti i record di esempio? I tuoi record restano.',
        'steps' => [
            'first_record' => [
                'label' => 'Aggiungi la tua prima persona',
                'description' => 'Inserisci una persona reale nel CRM e il resto viene da sé',
            ],
            'sync_email' => [
                'label' => 'Sincronizza il tuo account email',
                'description' => 'Collega il tuo account email per portare conversazioni e riunioni nel CRM',
                'syncing' => 'Sincronizzazione delle email…',
                'syncing_percent' => 'Sincronizzazione delle email (:percent%)',
            ],
            'import' => [
                'label' => 'Importa i tuoi record esistenti',
                'description' => 'Porta un CSV dal tuo foglio di calcolo o dal tuo vecchio CRM',
            ],
            'invite' => [
                'label' => 'Invita un collega',
                'description' => 'Le pipeline condivise funzionano meglio di quelle private',
            ],
            'ask_rela' => [
                'label' => 'Chiedi a Rela della tua pipeline',
                'label_empty' => 'Chiedi a Rela come iniziare',
                'description' => 'Il tuo assistente può leggere, scrivere in bozza e aggiornare i record al posto tuo',
                'prompt' => 'Cosa c\'è nella mia pipeline in questo momento?',
                'prompt_empty' => 'Come puoi aiutarmi a configurare questo spazio di lavoro?',
            ],
        ],
    ],
    'meetings' => [
        'heading' => 'Riunioni',
        'empty' => [
            'title' => 'Nessuna riunione',
            'description' => 'Scegli un\'altra data per pianificare in anticipo o rivedere le riunioni passate.',
            'next_with_meetings' => 'Prossimo giorno con riunioni',
        ],
        'disconnected' => [
            'title' => 'Trasforma le riunioni in opportunità',
            'description' => 'Sincronizza il tuo calendario per avere subito il contesto delle riunioni',
        ],
        'date' => [
            'today' => 'Oggi,',
            'tomorrow' => 'Domani,',
            'yesterday' => 'Ieri,',
            'other' => ':weekday,',
        ],
        'previous_day' => 'Giorno precedente',
        'next_day' => 'Giorno successivo',
        'pick_date' => 'Cambia data, attualmente :date',
        'more_actions' => 'Altre azioni sulle riunioni',
        'go_to_today' => 'Vai a oggi',
        'calendar_settings' => 'Impostazioni del calendario',
        'open' => 'Apri riunione',
        'open_named' => 'Apri :title',
        'expand_participants' => 'Mostra i partecipanti di :title',
        'collapse_participants' => 'Nascondi i partecipanti di :title',
        'all_day' => 'Tutto il giorno',
        'more_participants' => '+:count',
        'happening_now' => 'In corso',
        'time_range' => 'Dalle :start alle :end',
        'load_more' => 'Carica altre',
        'syncing' => [
            'title' => 'Sincronizzazione',
            'title_with_percent' => 'Sincronizzazione (:percent%)',
            'description_initial' => 'Stiamo elaborando le tue email e gli eventi del calendario…',
            'description_update' => 'Ricerca di nuove email e aggiornamenti del calendario…',
            'emails_processed' => '{1}:count email sincronizzata|[2,*]:count email sincronizzate',
            'meetings_processed' => '{1}:count riunione sincronizzata|[2,*]:count riunioni sincronizzate',
            'emails_updated' => '{1}:count nuova email|[2,*]:count nuove email',
            'meetings_updated' => '{1}:count riunione aggiornata|[2,*]:count riunioni aggiornate',
        ],
    ],
    'tasks' => [
        'heading' => 'Attività',
        'view_all' => 'Vedi tutte',
        'create_action_label' => 'Nuova attività',
        'complete' => 'Segna come completata',
        'completed' => 'Attività completata',
        'empty' => [
            'title' => 'Resta al passo con il lavoro',
            'description' => 'Crea attività per te o per il tuo team e tieni traccia dei prossimi passi',
        ],
    ],
];
