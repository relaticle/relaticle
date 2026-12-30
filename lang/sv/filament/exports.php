<?php

declare(strict_types=1);

return [
    'columns' => [
        'id' => 'ID',
        'workspace' => 'Arbetsyta',
        'account_owner' => 'Kundansvarig',
        'creator' => 'Skapad av',
        'creation_source' => 'Skapandekälla',
        'created_at' => 'Skapad',
        'updated_at' => 'Uppdaterad',
        'deleted_at' => 'Borttagen',
        'company_name' => 'Företagsnamn',
        'people_count' => 'Antal personer',
        'opportunities_count' => 'Antal affärsmöjligheter',
        'opportunity_name' => 'Namn på affärsmöjlighet',
        'company' => 'Företag',
        'contact_person' => 'Kontaktperson',
        'notes_count' => 'Antal anteckningar',
        'tasks_count' => 'Antal uppgifter',
        'person_name' => 'Namn',
        'title' => 'Titel',
    ],

    'notifications' => [
        'completed' => [
            'company' => [
                'body' => 'Din export av företag är klar och :rows exporterades.',
                'failed' => ':rows kunde inte exporteras.',
            ],
            'note' => [
                'body' => 'Din export av anteckningar är klar och :rows exporterades.',
                'failed' => ':rows kunde inte exporteras.',
            ],
            'opportunity' => [
                'body' => 'Din export av affärsmöjligheter är klar och :rows exporterades.',
                'failed' => ':rows kunde inte exporteras.',
            ],
            'people' => [
                'body' => 'Din export av personer är klar och :rows exporterades.',
                'failed' => ':rows kunde inte exporteras.',
            ],
            'task' => [
                'body' => 'Din export av uppgifter är klar och :rows exporterades.',
                'failed' => ':rows kunde inte exporteras.',
            ],
        ],
    ],
];
