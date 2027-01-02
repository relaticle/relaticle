<?php

declare(strict_types=1);

return [
    'active' => '有効',
    'trialing' => '試用中',
    'past_due' => '支払い遅延',
    'unpaid' => '未払い',
    'canceled' => 'キャンセル済み',
    'incomplete' => '未完了',
    'incomplete_expired' => '未完了（期限切れ）',
    'paused' => '一時停止中',
    'descriptions' => [
        'active' => '支払い済みで最新の状態です。直近の請求書は正常に決済されました。',
        'trialing' => 'Stripe の試用期間中です。まだ請求は発生していません。',
        'past_due' => '直近の請求書の決済に失敗しました。Stripe が再試行しており、再試行が打ち切られるまでアクセスは維持されます。',
        'unpaid' => 'Stripe の再試行がすべて失敗し、再試行を停止しました。アクセスはできなくなっています。',
        'canceled' => '終了しました。今後、請求書は発行されません。',
        'incomplete' => '最初の支払いが完了しなかったため、サブスクリプションは開始されませんでした。',
        'incomplete_expired' => '最初の支払いが行われなかったため、Stripe が申し込みを期限切れにしました。',
        'paused' => '支払い方法が登録されないまま試用期間が終了したため、一時停止中です。',
    ],
];
