<?php

declare(strict_types=1);

return [
    'past_due' => '支払い期限超過',
    'subscribed' => 'サブスクリプション中',
    'enterprise' => 'Enterprise',
    'trialing' => '試用期間中',
    'grandfathered' => '無料（レガシー）',
    'subscription_ended' => 'サブスクリプション終了',
    'trial_ended' => '試用期間終了',
    'granted' => '付与済み',
    'free' => '無料',
    'descriptions' => [
        'past_due' => '有料のサブスクリプションで、直近の請求が失敗しています。Stripe が解約するまで、アクセスは維持されます。',
        'subscribed' => '稼働中の Stripe サブスクリプションで Cloud Pro または Cloud Scale を支払っています。',
        'enterprise' => '手動で Enterprise プランに設定されています。セルフサービスの価格はありません。',
        'trialing' => '有効期限内の Pro 試用期間中です。まだ請求は発生していません。',
        'grandfathered' => '請求機能の提供開始前から存在していたため、ホスト版へのアクセスは今後も無料です。',
        'subscription_ended' => '有料のサブスクリプションが、後続なしで終了しました。オーナーが再度サブスクリプションに登録するまで、ホスト版へのアクセスは一時停止されます。',
        'trial_ended' => 'Pro の試用期間がサブスクリプションなしで終了しました。オーナーがサブスクリプションに登録するまで、ホスト版へのアクセスは一時停止されます。',
        'granted' => 'サブスクリプションや試用期間なしで、手動で有料プランが付与されています。',
        'free' => 'サブスクリプション、試用期間、レガシー無料のいずれもありません。請求機能が有効な間、ホスト版へのアクセスは一時停止されます。',
    ],
];
