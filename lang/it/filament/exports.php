<?php

declare(strict_types=1);

return [
    'columns' => [
        'id' => 'ID',
        'workspace' => 'Spazio di lavoro',
        'account_owner' => 'Responsabile',
        'creator' => 'Creato da',
        'creation_source' => 'Origine della creazione',
        'created_at' => 'Creato il',
        'updated_at' => 'Aggiornato il',
        'deleted_at' => 'Eliminato il',
        'company_name' => 'Nome azienda',
        'people_count' => 'Numero di persone',
        'opportunities_count' => 'Numero di opportunità',
        'opportunity_name' => 'Nome opportunità',
        'company' => 'Azienda',
        'contact_person' => 'Referente',
        'notes_count' => 'Numero di note',
        'tasks_count' => 'Numero di attività',
        'person_name' => 'Nome',
        'title' => 'Qualifica',
        'companies' => 'Aziende',
        'people' => 'Persone',
        'opportunity_id' => 'ID opportunità',
        'assignee_email' => 'Email assegnatario',
    ],
    'notifications' => [
        'completed' => [
            'company' => [
                'body' => 'L\'esportazione delle tue aziende è stata completata (:rows).',
                'failed' => 'Esportazione non riuscita per :rows.',
            ],
            'note' => [
                'body' => 'L\'esportazione delle tue note è stata completata (:rows).',
                'failed' => 'Esportazione non riuscita per :rows.',
            ],
            'opportunity' => [
                'body' => 'L\'esportazione delle tue opportunità è stata completata (:rows).',
                'failed' => 'Esportazione non riuscita per :rows.',
            ],
            'people' => [
                'body' => 'L\'esportazione delle tue persone è stata completata (:rows).',
                'failed' => 'Esportazione non riuscita per :rows.',
            ],
            'task' => [
                'body' => 'L\'esportazione delle tue attività è stata completata (:rows).',
                'failed' => 'Esportazione non riuscita per :rows.',
            ],
        ],
    ],
];
