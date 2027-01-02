<?php

declare(strict_types=1);

return [
    'title' => '署名',
    'heading' => 'メール署名',
    'default_badge' => '既定',
    'empty' => '署名はまだありません。追加するには「:action」を選択してください。',
    'actions' => [
        'create' => '新しい署名',
        'edit' => '編集',
        'delete' => '削除',
    ],
    'fields' => [
        'connected_account' => 'メールボックス',
        'name' => '署名名',
        'content' => '署名の内容',
        'is_default' => 'このメールボックスの既定にする',
    ],
    'notifications' => [
        'created' => '署名を作成しました。',
        'updated' => '署名を更新しました。',
        'deleted' => '署名を削除しました。',
    ],
];
