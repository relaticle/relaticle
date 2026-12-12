<?php

declare(strict_types=1);

return [
    'actions' => [
        'compose' => [
            'label' => '作成',
            'tooltip' => 'キーボードショートカット：C',
        ],
        'compose_email' => [
            'label' => 'メールを作成',
        ],
        'undo' => [
            'label' => '元に戻す',
        ],
        'cancel_send' => [
            'label' => '送信をキャンセル',
        ],
    ],
    'notifications' => [
        'queued' => [
            'title' => 'メールを送信待ちにしました',
            'body' => 'メールを送信しています。',
        ],
        'cancelled' => [
            'title' => '送信をキャンセルしました',
        ],
        'held' => [
            'title' => ':viaがメールを送信待ちにしました',
            'rescheduled_title' => ':viaがメールの日程を変更しました',
            'body' => '「:subject」は:minutes後に:recipientsへ送信されます。ワークスペース：:workspace。心当たりがない場合はキャンセルしてください。',
            'scheduled_body' => '「:subject」は:dateに:recipientsへ送信されます。ワークスペース：:workspace。心当たりがない場合はキャンセルしてください。',
            'sent_body' => '「:subject」を:recipientsに送信しました。ワークスペース：:workspace。',
            'cancelled_body' => ':recipientsあての「:subject」はキャンセルされ、送信されていません。ワークスペース：:workspace。',
            'failed_body' => ':recipientsあての「:subject」を送信できませんでした。ワークスペース：:workspace。',
            'sending_body' => '「:subject」を:recipientsに送信しています。ワークスペース：:workspace。',
            'waiting_body' => ':recipientsあての「:subject」は送信待ちです。ワークスペース：:workspace。心当たりがない場合はキャンセルしてください。',
            'minutes' => ':count分|:count分',
        ],
        'too_late' => [
            'title' => '手遅れです。メールはすでに送信されました',
        ],
        'not_found' => [
            'title' => 'そのメールが見つかりませんでした',
        ],
    ],
    'fields' => [
        'template' => [
            'label' => 'テンプレート',
            'placeholder' => 'テンプレートを適用…',
        ],
        'body' => [
            'label' => '本文',
        ],
        'signature' => [
            'label' => '署名',
            'placeholder' => '署名なし',
        ],
    ],
    'sections' => [
        'settings' => [
            'description' => 'このメールのプライバシー、送信日時、署名に関する設定です。',
        ],
    ],
];
