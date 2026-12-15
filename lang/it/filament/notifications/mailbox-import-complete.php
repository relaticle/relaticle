<?php

declare(strict_types=1);

return [
    'title' => 'Importazione completata',
    'title_with_issues' => 'Importazione terminata con problemi',
    'body' => 'Importazione completata: :imported.',
    'body_with_issues' => 'Importazione terminata con problemi: :imported. :failures',
    'imported_emails' => '{0}:count email|{1}:count email|[2,*]:count email',
    'imported_calendar_events' => '{0}:count eventi del calendario|{1}:count evento del calendario|[2,*]:count eventi del calendario',
    'imported_with_calendar' => ':emails e :events',
    'imported_without_calendar' => ':emails',
    'failed_messages' => '{1}Non è stato possibile importare :count messaggio|[2,*]Non è stato possibile importare :count messaggi',
    'failed_calendar_events' => '{1}Non è stato possibile importare :count evento del calendario|[2,*]Non è stato possibile importare :count eventi del calendario',
    'calendar_did_not_finish' => 'L\'importazione del calendario non è stata completata.',
    'email_history_did_not_finish' => 'Non è stato possibile importare le email meno recenti.',
    'retry_success' => [
        'title' => 'Nuovo tentativo di importazione completato',
        'body' => 'I messaggi mancanti di :email sono stati importati. Ora in Relaticle ci sono :imported.',
    ],
    'actions' => [
        'retry' => 'Riprova',
        'open_inbox' => 'Apri posta in arrivo',
    ],
    'retry' => [
        'queued' => [
            'title' => 'Nuovo tentativo in coda.',
            'body' => 'Stiamo riprovando a importare gli elementi non riusciti. Ti avviseremo al termine.',
        ],
        'unavailable' => [
            'title' => 'Nuovo tentativo non disponibile',
            'body' => 'Per questa importazione non ci sono elementi non riusciti da riprovare.',
        ],
    ],
    'mail' => [
        'subject' => 'L\'importazione della tua casella di posta è completata',
        'subject_with_issues' => 'L\'importazione della tua casella di posta è terminata con problemi',
        'retry_subject' => 'Il nuovo tentativo di importazione della tua casella di posta è riuscito',
        'greeting' => 'Ciao :name,',
        'line' => 'Importazione da :email completata: :imported. Le nuove email continueranno a essere sincronizzate automaticamente.',
        'line_with_issues' => 'Importazione da :email terminata con problemi: :imported. :failures',
        'retry_line' => 'Abbiamo importato i messaggi mancanti di :email. Ora in Relaticle ci sono :imported.',
    ],
];
