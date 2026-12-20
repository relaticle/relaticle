<?php

declare(strict_types=1);

return [
    'columns' => [
        'id' => 'ID',
        'workspace' => 'Workspace',
        'account_owner' => 'Account Owner',
        'creator' => 'Created By',
        'creation_source' => 'Creation Source',
        'created_at' => 'Created At',
        'updated_at' => 'Updated At',
        'deleted_at' => 'Deleted At',
        'company_name' => 'Company Name',
        'people_count' => 'Number of People',
        'opportunities_count' => 'Number of Opportunities',
        'opportunity_name' => 'Opportunity Name',
        'company' => 'Company',
        'contact_person' => 'Point of Contact',
        'notes_count' => 'Number of Notes',
        'tasks_count' => 'Number of Tasks',
        'person_name' => 'Name',
        'title' => 'Title',
        'companies' => 'Companies',
        'people' => 'People',
        'opportunity_id' => 'Opportunity ID',
        'assignee_email' => 'Assignee Email',
    ],

    'notifications' => [
        'completed' => [
            'company' => [
                'body' => 'Your company export has completed and :rows exported.',
                'failed' => ':rows failed to export.',
            ],
            'note' => [
                'body' => 'Your note export has completed and :rows exported.',
                'failed' => ':rows failed to export.',
            ],
            'opportunity' => [
                'body' => 'Your opportunity export has completed and :rows exported.',
                'failed' => ':rows failed to export.',
            ],
            'people' => [
                'body' => 'Your people export has completed and :rows exported.',
                'failed' => ':rows failed to export.',
            ],
            'task' => [
                'body' => 'Your task export has completed and :rows exported.',
                'failed' => ':rows failed to export.',
            ],
        ],
    ],
];
