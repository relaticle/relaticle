<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Billing\Http\Controllers;

use App\Attributes\ActiveWorkspace;
use App\Contracts\Billing;
use App\Data\SubscriptionEnding;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Relaticle\Cloud\Billing\Actions\KeepWorkspaceSubscription;
use Throwable;

final readonly class CancellationController
{
    // Takes the cancellation back.
    public function destroy(#[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, Billing $billing, KeepWorkspaceSubscription $keep): RedirectResponse
    {
        $ending = $billing->subscriptionEnding($workspace);

        try {
            $isKept = $keep->execute($user, $workspace);
        } catch (AuthorizationException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            report($exception);
            $isKept = false;
        }

        Inertia::flash('toast', $isKept && $ending instanceof SubscriptionEnding
            ? ['status' => 'success', 'title' => $ending->keptMessage]
            : ['status' => 'danger', 'title' => __('cloud::billing.keep.failed')]);

        return back();
    }
}
