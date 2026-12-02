<?php

declare(strict_types=1);

return [
    'fields' => [
        'name' => [
            'label' => 'Template name',
        ],
        'subject' => [
            'label' => 'Subject',
        ],
        'body_html' => [
            'label' => 'Body',
        ],
        'is_shared' => [
            'label' => 'Share with workspace',
            'helper_text' => 'Everyone in your workspace can use this template.',
        ],
    ],

    'columns' => [
        'name' => [
            'label' => 'Name',
        ],
        'subject' => [
            'label' => 'Subject',
            'placeholder' => '—',
        ],
        'is_shared' => [
            'label' => 'Shared',
            'shared' => 'Shared with workspace',
            'private' => 'Only you',
        ],
        'creator' => [
            'label' => 'Created by',
            'placeholder' => '—',
        ],
        'created_at' => [
            'label' => 'Created',
        ],
    ],

    'empty' => [
        'heading' => 'No templates',
        'description' => 'Save a message you send often so you can reuse it.',
    ],

    'actions' => [
        'create' => [
            'label' => 'New template',
        ],
        'edit' => [
            'label' => 'Edit template',
        ],
        'delete' => [
            'label' => 'Delete',
        ],
        'bulk_delete' => [
            'label' => 'Delete selected',
        ],
    ],
];
