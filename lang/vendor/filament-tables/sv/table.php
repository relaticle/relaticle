<?php

declare(strict_types=1);

return [

    'actions' => [

        'move_record_down' => [
            'label' => 'Flytta ner :label',
        ],

        'move_record_up' => [
            'label' => 'Flytta upp :label',
        ],

    ],

    'column_manager' => [

        'actions' => [

            'move_down' => [
                'label' => 'Flytta ner :column',
            ],

            'move_up' => [
                'label' => 'Flytta upp :column',
            ],

        ],

        'position' => 'Position :position av :count.',

        'position_in_group' => 'Position :position av :count i :group.',

        'reordered' => ':column flyttad till position :position av :count.',

        'reordered_deferred' => ':column flyttad till position :position av :count. Klicka på Använd kolumner för att spara dina ändringar.',

        'reordered_in_group' => ':column flyttad till position :position av :count i :group.',

        'reordered_in_group_deferred' => ':column flyttad till position :position av :count i :group. Klicka på Använd kolumner för att spara dina ändringar.',

    ],

    'columns' => [

        'editable' => [
            'failure' => 'Sparandet kunde inte bekräftas. Ladda om sidan innan du försöker igen.',
            'saved' => 'Ändring sparad.',
            'saving' => 'Sparar ändring...',
            'unavailable' => 'Det här objektet kan inte längre redigeras.',
        ],

    ],

    'reordering' => [
        'moved' => ':label flyttad till position :position av :count.',
        'position' => ':label, position :position av :count.',
    ],

];
