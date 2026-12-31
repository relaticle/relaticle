<?php

declare(strict_types=1);

namespace App\Web\Workspaces\Controllers;

use App\Actions\Jetstream\AcceptWorkspaceInvitation;
use App\Actions\Jetstream\DeclineWorkspaceInvitation;
use App\Data\Notice;
use App\Domain\Workspaces\Queries\PendingInvitationsQuery;
use App\Models\User;
use App\Models\WorkspaceInvitation;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpKernel\Exception\HttpException;

final readonly class PendingInvitationController
{
    public function __construct(private PendingInvitationsQuery $invitations) {}

    public function update(#[RouteParameter('invitation')] string $id, #[CurrentUser] User $user, AcceptWorkspaceInvitation $accept): JsonResponse
    {
        $invitation = $this->find($user, $id);

        if (! $invitation instanceof WorkspaceInvitation) {
            return $this->tell($this->noLongerValid());
        }

        try {
            $workspace = $accept->execute($user, $invitation);
        } catch (HttpException $exception) {
            return $this->tell(new Notice('danger', $exception->getMessage()));
        }

        // The home of the workspace just joined. It tells the member itself.
        Filament::setTenant($workspace, isQuiet: true);
        Notification::make()->title(__('workspaces.accept.joined', ['workspace' => $workspace->name]))->success()->send();

        return response()->json(['url' => Filament::getHomeUrl()]);
    }

    public function destroy(#[RouteParameter('invitation')] string $id, #[CurrentUser] User $user, DeclineWorkspaceInvitation $decline): JsonResponse
    {
        $invitation = $this->find($user, $id);

        if (! $invitation instanceof WorkspaceInvitation) {
            return $this->tell($this->noLongerValid());
        }

        $decline->decline($user, $invitation);

        return $this->tell(new Notice('success', __('workspaces.pending_for_user.declined')));
    }

    private function find(User $user, string $id): ?WorkspaceInvitation
    {
        return $this->invitations->for($user)->firstWhere('id', $id);
    }

    private function noLongerValid(): Notice
    {
        return new Notice('danger', __('workspaces.accept.no_longer_valid'));
    }

    private function tell(Notice $notice): JsonResponse
    {
        return response()->json(['notice' => $notice]);
    }
}
