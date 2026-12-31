<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Actions;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Relaticle\EmailIntegration\Data\NewAddresses;
use Relaticle\EmailIntegration\Enums\EmailBlocklistType;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\EmailBlocklist;

/**
 * Hides addresses and domains in one mailbox. An entry the mailbox already has stays as it is.
 */
final readonly class AddMailboxBlocklistEntries
{
    public function execute(User $actor, ConnectedAccount $mailbox, NewAddresses $new): void
    {
        abort_unless($mailbox->user_id === $actor->getKey(), 403);

        DB::transaction(function () use ($mailbox, $new): void {
            foreach ($new->rows() as ['type' => $type, 'value' => $value]) {
                EmailBlocklist::query()->firstOrCreate(['connected_account_id' => $mailbox->getKey(), 'type' => $type, 'value' => $value], [
                    'user_id' => $mailbox->user_id,
                    'workspace_id' => $mailbox->workspace_id,
                    'include_subdomains' => $type === EmailBlocklistType::DOMAIN && $new->withSubdomains,
                ]);
            }
        });
    }
}
