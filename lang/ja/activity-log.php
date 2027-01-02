<?php

declare(strict_types=1);

return [
    'events' => [
        'email_sent' => [
            'label' => 'メール送信',
            'inline' => 'メール送信',
            'badge' => '送信済み',
        ],
        'email_received' => [
            'label' => 'メール受信',
            'inline' => 'メール受信',
            'badge' => '受信済み',
        ],
        'note_created' => [
            'label' => 'メモ',
            'inline' => 'メモ',
        ],
        'task_created' => [
            'label' => 'タスク',
            'inline' => 'タスク',
        ],
        'meeting.created' => [
            'label' => 'ミーティングを予定',
            'inline' => 'ミーティングを予定',
        ],
        'meeting.cancelled' => [
            'label' => 'ミーティングをキャンセル',
            'inline' => 'ミーティングをキャンセル',
        ],
    ],
];
