<?php

declare(strict_types=1);

return [
    'approved' => [
        'title' => 'メールへのアクセスが承認されました',
        'body' => ':ownerがあなたのリクエストを承認しました。',
        'body_without_owner' => 'リクエストが承認されました。',
    ],

    'denied' => [
        'title' => 'メールへのアクセスが拒否されました',
        'body' => ':ownerがあなたのリクエストを拒否しました。',
        'body_without_owner' => 'リクエストが拒否されました。',
    ],

    'expired' => [
        'title' => 'メールへのアクセスリクエストが期限切れになりました',
        'body' => ':ownerが期限内に応答しませんでした。',
        'body_without_owner' => 'リクエストは応答がないまま期限切れになりました。',
    ],

    'mail' => [
        'subject_line' => '件名：:subject',
        'action_view' => 'メールを表示',
        'action_open' => 'Relaticle を開く',
    ],
];
