<?php

declare(strict_types=1);

return [
    'columns' => [
        'id' => 'ID',
        'workspace' => 'ワークスペース',
        'account_owner' => '担当オーナー',
        'creator' => '作成者',
        'creation_source' => '作成元',
        'created_at' => '作成日時',
        'updated_at' => '更新日時',
        'deleted_at' => '削除日時',
        'company_name' => '会社名',
        'people_count' => '人物の数',
        'opportunities_count' => '商談の数',
        'opportunity_name' => '商談名',
        'company' => '会社',
        'contact_person' => '窓口担当者',
        'notes_count' => 'メモの数',
        'tasks_count' => 'タスクの数',
        'person_name' => '名前',
        'title' => 'タイトル',
    ],

    'notifications' => [
        'completed' => [
            'company' => [
                'body' => '会社のエクスポートが完了し、:rowsをエクスポートしました。',
                'failed' => ':rowsのエクスポートに失敗しました。',
            ],
            'note' => [
                'body' => 'メモのエクスポートが完了し、:rowsをエクスポートしました。',
                'failed' => ':rowsのエクスポートに失敗しました。',
            ],
            'opportunity' => [
                'body' => '商談のエクスポートが完了し、:rowsをエクスポートしました。',
                'failed' => ':rowsのエクスポートに失敗しました。',
            ],
            'people' => [
                'body' => '人物のエクスポートが完了し、:rowsをエクスポートしました。',
                'failed' => ':rowsのエクスポートに失敗しました。',
            ],
            'task' => [
                'body' => 'タスクのエクスポートが完了し、:rowsをエクスポートしました。',
                'failed' => ':rowsのエクスポートに失敗しました。',
            ],
        ],
    ],
];
