<?php

declare(strict_types=1);

return [
    'title' => 'ワークスペースのセットアップ',
    'opens_in_new_tab' => '（新しいタブで開きます）',
    'assistant_prompt' => '今のクライアントを Relaticle に移してください。会社と一緒に仕事をしている人物をそれぞれ追加し、まだ進行中のものには商談を追加してください。',
    'buttons' => [
        'add_client' => [
            'label' => 'クライアントを追加',
            'prompt' => '仕事をしている会社と、そこにいる人物を追加したいです。詳細を質問してください。',
        ],
        'show_synced' => [
            'label' => '同期された会社を表示',
            'prompt' => 'メールボックスから同期された会社を表示してください。',
        ],
        'add_outside_email' => [
            'label' => 'メールにない相手を追加',
            'prompt' => 'メールにない人物または会社を追加したいです。詳細を質問してください。',
        ],
        'upload_file' => [
            'label' => 'ファイルをアップロード',
        ],
        'connect_assistant' => [
            'label' => 'Claude または ChatGPT を接続',
            'prompt' => 'Claude または ChatGPT をこのワークスペースに接続するにはどうすればよいですか？',
        ],
        'pick_first' => [
            'label' => '最初に取り組む相手を選ぶ',
            'prompt' => '届いたばかりの会社を表示してください。最初に取り組む相手を選びたいです。',
        ],
        'later' => [
            'label' => '後で',
            'prompt' => '最初に取り組む相手は後で選びます。',
        ],
    ],
];
