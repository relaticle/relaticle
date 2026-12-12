<?php

declare(strict_types=1);

return [
    'title' => 'アクティビティログ',
    'modal_description' => 'このレコードのメール、メモ、タスクをまとめた履歴です。',
    'close' => '閉じる',
    'empty_state' => 'アクティビティはまだありません。',
    'load_more' => 'さらに読み込む',
    'loading' => '読み込み中…',
    'scroll_to_load_more' => 'スクロールしてさらに読み込む…',

    'groups' => [
        'this_week' => '今週',
        'last_week' => '先週',
        'week_of' => ':dateの週',
    ],

    'summary' => [
        'updated' => ':causerが:subjectを更新しました',
        'changed_field' => ':causerが:fieldを変更しました',
        'changed_attributes' => ':causerが:count件の属性を変更しました',
        'fallback' => ':causerが:subjectを:verb',
        'this_record' => 'このレコード',
    ],

    'entry' => [
        'changed' => '変更しました',
        'attributes' => ':count件の属性',
    ],
];
