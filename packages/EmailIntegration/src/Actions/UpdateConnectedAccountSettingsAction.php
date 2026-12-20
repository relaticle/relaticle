<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Actions;

use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Services\InboundCoverage;

final readonly class UpdateConnectedAccountSettingsAction
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(ConnectedAccount $account, array $data): void
    {
        $pausesInbound = $account->sync_inbox && ! $data['sync_inbox'];
        $account->update([
            'sync_inbox' => $data['sync_inbox'],
            'sync_sent' => $data['sync_sent'],
            'hourly_send_limit' => filled($data['hourly_send_limit'] ?? null) ? (int) $data['hourly_send_limit'] : null,
            'daily_send_limit' => filled($data['daily_send_limit'] ?? null) ? (int) $data['daily_send_limit'] : null,
        ]);

        if ($pausesInbound) {
            InboundCoverage::gap($account, InboundCoverage::INBOUND_WAS_OFF);
        }
    }
}
