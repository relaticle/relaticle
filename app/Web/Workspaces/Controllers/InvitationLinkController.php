<?php

declare(strict_types=1);

namespace App\Web\Workspaces\Controllers;

use App\Domain\Workspaces\Actions\JoinByInvitation;
use App\Domain\Workspaces\Actions\OpenInvitation;
use App\Domain\Workspaces\Data\OpenedInvitation;
use App\Domain\Workspaces\Enums\InvitationState;
use App\Models\User;
use App\Models\Workspace;
use App\Web\Frame\Support\StandalonePage;
use App\Web\Workspaces\ViewModels\InvitationLinkViewModel;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * The page behind the link in an invitation mail. Opening it changes nothing, and only `store` joins.
 */
final readonly class InvitationLinkController implements StandalonePage
{
    public function show(Request $request, #[CurrentUser] User $user, string $token, OpenInvitation $open): Response
    {
        return $this->answer($request, $user, $token, $open->execute($user, $token));
    }

    public function store(Request $request, #[CurrentUser] User $user, string $token, JoinByInvitation $join): Response
    {
        return $this->answer($request, $user, $token, $join->execute($user, $token));
    }

    private function answer(Request $request, User $user, string $token, OpenedInvitation $opened): Response
    {
        if ($opened->state !== InvitationState::Joined || ! $opened->workspace instanceof Workspace) {
            return Inertia::render('Steps/Invitation', new InvitationLinkViewModel($opened, $user, $token))
                ->toResponse($request)
                ->setStatusCode($opened->state === InvitationState::Deleting ? 410 : 200);
        }

        Filament::setTenant($opened->workspace, isQuiet: true);
        Notification::make()->title($opened->notice)->success()->send();

        return redirect()->to(Filament::getHomeUrl() ?? url()->getAppUrl());
    }
}
