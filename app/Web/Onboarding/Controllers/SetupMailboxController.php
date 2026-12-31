<?php

declare(strict_types=1);

namespace App\Web\Onboarding\Controllers;

use App\Actions\Onboarding\MoveWorkspaceSetup;
use App\Attributes\ActiveWorkspace;
use App\Domain\Onboarding\Actions\ReturnToMailboxStep;
use App\Domain\Onboarding\Support\MailboxOffer;
use App\Enums\WorkspaceSetupStep;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Relaticle\EmailIntegration\Support\MailboxOAuthWorkspace;

final readonly class SetupMailboxController
{
    /**
     * Answers with the page of the provider, which leads back to the setup.
     */
    public function store(Request $request, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, MailboxOffer $offer): JsonResponse
    {
        abort_unless($workspace->user_id === $user->getKey(), 403);

        if ($workspace->onboarding_step !== WorkspaceSetupStep::Email || ! $offer->isOpen()) {
            return response()->json();
        }

        ['provider' => $provider] = $request->validate(['provider' => ['required', 'string', Rule::in($offer->providersFor($user))]]);

        return response()->json(['url' => MailboxOAuthWorkspace::redirectUrl($provider, $workspace, route('filament.app.pages.setup', ['tenant' => $workspace->slug]))]);
    }

    public function update(#[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, ReturnToMailboxStep $return): JsonResponse
    {
        $return->execute($user, $workspace);

        return response()->json();
    }

    public function destroy(#[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, MoveWorkspaceSetup $move): JsonResponse
    {
        $move->execute($user, $workspace, WorkspaceSetupStep::Email, WorkspaceSetupStep::UseCase);

        return response()->json();
    }
}
