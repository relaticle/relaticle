<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Billing\Actions;

use App\Enums\WorkspaceCapability;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Auth\Access\AuthorizationException;
use Relaticle\Cloud\Billing\Filament\Billing;

final readonly class OpenBillingPortal
{
    /** @throws AuthorizationException */
    public function execute(User $user, Workspace $workspace): string
    {
        throw_unless($user->hasWorkspaceCapability($workspace->getKey(), WorkspaceCapability::BillingManage), AuthorizationException::class);

        $configuration = $workspace->plan->isManaged() ? config('services.stripe.portal_configurations.managed') : null;

        return $workspace->billingPortalUrl(
            Billing::getUrl(panel: 'app', tenant: $workspace),
            $configuration === null ? [] : ['configuration' => $configuration],
        );
    }
}
