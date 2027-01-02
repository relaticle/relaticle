<?php

declare(strict_types=1);

return [
    'title' => '送信トレイ',
    'columns' => [
        'recipients' => '宛先',
        'scheduled_for' => '送信予定',
        'type' => '種類',
    ],
    'priorities' => [
        'priority' => '個別メール',
        'bulk' => '一括送信',
    ],
    'batch_statuses' => [
        'queued' => '送信待ち',
        'sending' => '送信中',
        'completed' => '完了',
        'partial_failure' => '一部失敗',
    ],
    'filters' => [
        'status' => 'ステータス',
        'status_indicator' => 'ステータス：:status',
    ],
    'tabs' => [
        'queued' => '送信待ち',
        'scheduled' => '予約済み',
        'sending' => '送信中',
        'failed' => '失敗',
        'sent' => '過去 24 時間に送信',
    ],
    'actions' => [
        'reschedule_field' => '送信日時',
        'bulk_cancel' => '選択したものをキャンセル',
        'cancel' => 'キャンセル',
        'reschedule' => '日程を変更',
        'retry' => '再試行',
    ],
    'notifications' => [
        'cancelled' => 'キャンセルしました',
        'rescheduled' => '日程を変更しました',
        'retry_queued' => '再試行を受け付けました',
        'bulk_cancelled' => '{1}1 件のメールをキャンセルしました|[2,*]:count件のメールをキャンセルしました',
        'bulk_cancelled_with_skipped' => ':cancelled件をキャンセルし、すでに送信中だった:skipped件をスキップしました',
    ],
];
