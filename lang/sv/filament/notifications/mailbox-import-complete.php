<?php

declare(strict_types=1);

return [
    'title' => 'Importen är klar',
    'title_with_issues' => 'Importen slutfördes med problem',
    'body' => 'Importen är klar: :imported.',
    'body_with_issues' => 'Importen slutfördes med problem: :imported. :failures',
    'imported_emails' => '{0}:count e-postmeddelanden|{1}:count e-postmeddelande|[2,*]:count e-postmeddelanden',
    'imported_calendar_events' => '{0}:count kalenderhändelser|{1}:count kalenderhändelse|[2,*]:count kalenderhändelser',
    'imported_with_calendar' => ':emails och :events',
    'imported_without_calendar' => ':emails',
    'failed_messages' => '{1}:count meddelande kunde inte importeras|[2,*]:count meddelanden kunde inte importeras',
    'failed_calendar_events' => '{1}:count kalenderhändelse kunde inte importeras|[2,*]:count kalenderhändelser kunde inte importeras',
    'calendar_did_not_finish' => 'Kalenderimporten slutfördes inte.',
    'email_history_did_not_finish' => 'Äldre e-post kunde inte importeras.',
    'retry_success' => [
        'title' => 'Nytt importförsök slutfört',
        'body' => 'Tidigare saknade meddelanden från :email har importerats. :imported finns nu i Relaticle.',
    ],
    'actions' => [
        'retry' => 'Försök igen',
        'open_inbox' => 'Öppna inkorgen',
    ],
    'retry' => [
        'queued' => [
            'title' => 'Nytt försök köat.',
            'body' => 'Vi försöker importera det som misslyckades igen. Vi meddelar dig när det är klart.',
        ],
        'unavailable' => [
            'title' => 'Nytt försök inte tillgängligt',
            'body' => 'Det finns inga misslyckade importer att försöka igen för den här importen.',
        ],
    ],
    'mail' => [
        'subject' => 'Din brevlådeimport är klar',
        'subject_with_issues' => 'Din brevlådeimport slutfördes med problem',
        'retry_subject' => 'Ditt nya försök att importera brevlådan lyckades',
        'greeting' => 'Hej :name,',
        'line' => 'Importen är klar: :imported importerades från :email. Ny e-post synkroniseras fortsättningsvis automatiskt.',
        'line_with_issues' => 'Importen slutfördes med problem: :imported importerades från :email. :failures',
        'retry_line' => 'Vi importerade meddelandena som saknades från :email. :imported finns nu i Relaticle.',
    ],
];
