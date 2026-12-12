<?php

declare(strict_types=1);

return [
    'logo' => [
        'description' => 'PNG、JPEG、WebP 形式、:maxまで。',
        'upload' => 'アップロード',
        'replace' => '置き換え',
        'remove' => '削除',
        'failed' => 'アップロードに失敗しました。もう一度お試しください。',
    ],
    'errors' => [
        'busy' => 'アップロードを処理中です。しばらくしてからもう一度お試しください。',
        'too_large' => 'ファイルが:max MB を超えています。',
        'mime_not_allowed' => ':mime形式のファイルは受け付けられません。使用できる形式：:allowed。',
        'extension_missing' => 'ファイル名に拡張子を付けてください。使用できる形式：:allowed。',
        'not_found' => 'アップロードが見つからないか、期限切れです。',
        'rate_limited' => 'アップロード上限に達しました。ワークスペースごとに 1 時間あたり 60 回までです。しばらくしてからもう一度お試しください。',
        'invalid_base64' => 'base64 のペイロードをデコードできませんでした。',
        'no_source' => 'base64 とファイル名の組、または upload_id のどちらか 1 つだけを渡してください。',
        'invalid_retention' => '保持期間は 1 時間以上にしてください。',
    ],
];
