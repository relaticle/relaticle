<?php

declare(strict_types=1);

return [
    'view_switcher' => [
        'board' => 'ボード',
        'cards' => 'カード',
        'opportunity_board' => 'パイプライン',
    ],

    'stage_order_failed' => 'ステージの順序を保存できませんでした。',

    'view_settings' => [
        'panel' => 'ボードビューの設定',
        'stage_actions' => ':stageの操作',
        'grouped_by' => 'グループ化',
        'lanes' => 'レーン',
        'no_lanes' => 'レーンなし',
        'no_lanes_short' => 'なし',
        'visible_columns' => '表示する列',
        'show_column' => ':columnを表示',
        'last_column' => '1 つの列は表示したままになります。',
        'no_value_column' => ':attributeなし',
        'show_labels' => '属性ラベルを表示',
        'hide_empty' => '空の属性を非表示',
        'visible_attributes' => '表示する属性',
        'attribute_actions' => ':attributeの操作',
        'remove_attribute' => 'カードから外す',
        'attribute_created_off_card' => ':nameを作成しました。この種類の属性はカードに表示されません。',
        'columns_grouped_by_created' => ':nameを作成しました。列はこの属性でグループ化されます。',
        'add_attribute' => 'ビューに属性を追加',
        'search_attributes' => ':entityの属性を検索…',
        'all_attributes_shown' => 'すべての属性がカードに表示されています',
        'no_attribute_matches' => '一致する属性はありません',
    ],

    'card_attributes' => [
        'description' => '説明',
        'checklist' => 'チェックリスト',
        'empty' => '空',
    ],

    'stage_menu' => [
        'nouns' => [
            'stage' => 'ステージ',
            'status' => 'ステータス',
            'option' => 'オプション',
        ],
        'add' => ':nounを追加',
        'add_placeholder' => '新しい:noun名',
        'name_taken' => '「:name」という:nounはすでに存在します。',
        'collapse' => ':nounを折りたたむ',
        'hide' => ':nounを非表示',
        'name' => 'この:nounの名前',
        'color' => 'この:nounの色を変更',
        'set_color' => '色を:colorに設定',
        'confetti' => '紙吹雪',
        'confetti_label' => 'カードがこの:nounに移動したときに紙吹雪を表示',
        'last_visible' => '表示されたままの:nounが 1 つ必要です。これを非表示にする前に、別のものを表示してください。',
        'delete' => ':nounを削除',
        'delete_heading' => '「:name」を削除しますか？',
        'delete_body' => '{1}:count件の:recordsに:attributeがなくなります。ビュー設定でオンの場合は、:column列に表示されます。|[2,*]:count件の:recordsに:attributeがなくなります。ビュー設定でオンの場合は、:column列に表示されます。',
        'changed' => '編集中に:nounの一覧が変更されました。ボードを再読み込みして、もう一度お試しください。',
        'delete_confirm' => '削除',
        'delete_only' => 'ボードには:nounが少なくとも 1 つ必要です。これを削除する前に、別のものを追加してください。',
        'delete_last_visible' => '表示されたままの:nounが 1 つ必要です。これを削除する前に、別のものを表示してください。',
        'records' => [
            'opportunity' => '商談|商談',
            'task' => 'タスク|タスク',
        ],
    ],

    'layout' => [
        'columns' => '列',
        'card_size' => 'カードのサイズ',
        'columns_collapsed' => '折りたたんだ列',
        'columns_expanded' => '展開した列',
        'compact' => 'コンパクトなカード',
        'full' => 'フルサイズのカード',
    ],

    'move_denied' => 'このカードを移動する権限がありません。',

    'sorted_no_reorder' => 'カードは:fieldで並べ替えられています。手動で並べるには、並べ替えを解除してください。',

    'move_to' => [
        'label' => '移動先',
        'moved' => ':columnに移動しました',
    ],

    'opportunities' => [
        'title' => '商談',
        'actions' => [
            'add' => '商談を追加',
            'edit' => '編集',
            'delete' => '削除',
        ],
        'form' => [
            'name_placeholder' => '商談のタイトルを入力',
        ],
        'badges' => [
            'today' => '本日締切',
            'tomorrow' => '明日締切',
            'overdue' => ':date（期限超過）',
        ],
        'groupings' => [
            'company' => '会社',
            'no_company' => '会社なし',
        ],
    ],

    'tasks' => [
        'title' => 'タスク',
        'actions' => [
            'add' => 'タスクを追加',
            'edit' => '編集',
            'delete' => '削除',
        ],
        'badges' => [
            'today' => '本日期限',
            'tomorrow' => '明日期限',
            'overdue' => ':date（期限超過）',
        ],
        'groupings' => [
            'assignee' => '担当者',
            'unassigned' => '未割り当て',
        ],
        'checklist_progress' => 'チェックリストの進捗',
        'checklist_progress_tooltip' => '{1}:total件中:checked件が完了|[2,*]:total件中:checked件が完了',
    ],
];
