<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Billing\Queries;

use App\Models\Workspace;
use Illuminate\Support\Facades\DB;
use Relaticle\Chat\Models\AiCreditTransaction;
use Relaticle\Cloud\Billing\Actions\GrantPurchasedCredits;

final readonly class CreditGrantsQuery
{
    private const string CHECKOUT_SESSION_PREFIX = 'cs_';

    /**
     * Whether a paid checkout still waits for its credits.
     */
    public function isPending(Workspace $workspace, ?string $checkoutSession): bool
    {
        if ($checkoutSession === null || ! str_starts_with($checkoutSession, self::CHECKOUT_SESSION_PREFIX)) {
            return false;
        }

        return AiCreditTransaction::query()
            ->where('workspace_id', $workspace->getKey())
            ->where('idempotency_key', GrantPurchasedCredits::IDEMPOTENCY_PREFIX.$checkoutSession)
            ->doesntExist();
    }

    /**
     * The workspace that uses the one set of trial credits its owner has.
     */
    public function trialWorkspaceName(Workspace $workspace): ?string
    {
        $grantWorkspaceId = DB::table('trial_credit_grants')->where('user_id', $workspace->user_id)->value('workspace_id');

        return $grantWorkspaceId === null ? null : Workspace::query()->whereKey($grantWorkspaceId)->value('name');
    }
}
