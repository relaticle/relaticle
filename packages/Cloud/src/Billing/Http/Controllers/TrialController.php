<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Billing\Http\Controllers;

use App\Attributes\ActiveWorkspace;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Relaticle\Cloud\Billing\Actions\StartProTrial;
use Relaticle\Cloud\Entitlements\PlanEntitlements;

final readonly class TrialController
{
    public function store(#[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, PlanEntitlements $entitlements, StartProTrial $start): RedirectResponse
    {
        $hasStarted = $entitlements->offersTrial($workspace) && $start->execute($user, $workspace);

        Inertia::flash('toast', $hasStarted
            ? ['status' => 'success', 'title' => __('cloud::billing.trial.started')]
            : ['status' => 'danger', 'title' => __('cloud::billing.trial.not_available')]);

        return back();
    }
}
