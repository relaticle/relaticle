<?php

declare(strict_types=1);

namespace App\Web\Workspaces\ViewModels;

use App\Domain\Workspaces\Data\OpenedInvitation;
use App\Domain\Workspaces\Enums\InvitationState;
use App\Models\User;
use App\Models\WorkspaceInvitation;
use App\Web\Workspaces\Presenters\InvitationCard;
use Inertia\ProvidesInertiaProperties;
use Inertia\RenderContext;

final readonly class InvitationLinkViewModel implements ProvidesInertiaProperties
{
    public function __construct(private OpenedInvitation $opened, private User $user, private string $token) {}

    /**
     * @return array<string, mixed>
     */
    public function toInertiaProperties(RenderContext $context): array
    {
        return [
            'state' => $this->opened->state->value,
            'card' => $this->card(),
            // Null when all that is left is to go on to the app.
            'action' => match ($this->opened->state) {
                InvitationState::Ready => route('workspace-invitations.token.join', ['token' => $this->token]),
                InvitationState::WrongAccount => route('workspace-invitations.token.switch', ['token' => $this->token]),
                default => null,
            },
            'app' => url()->getAppUrl(),
            'strings' => ['invitation' => ['joining_as' => __('workspaces.invitation.joining_as')]],
        ];
    }

    /**
     * @return array<string, ?string>
     */
    private function card(): array
    {
        $invitation = $this->opened->invitation;

        return match (true) {
            ! $invitation instanceof WorkspaceInvitation => [
                'heading' => __('workspaces.accept.expired.heading'),
                'text' => __('workspaces.accept.expired.body'),
                'accept' => __('workspaces.accept.expired.action'),
            ],
            $this->opened->state === InvitationState::WrongAccount => [
                'heading' => __('workspaces.accept.wrong_account.heading'),
                'text' => __('workspaces.accept.wrong_account.body', ['invited' => $invitation->email, 'current' => $this->user->email]),
                'accept' => __('workspaces.accept.wrong_account.switch'),
                'leave' => __('workspaces.accept.wrong_account.stay'),
            ],
            $this->opened->state === InvitationState::Deleting => [
                'heading' => __('workspaces.accept.deleting.heading', ['workspace' => $invitation->workspace->name]),
                'text' => __('workspaces.accept.deleting.body'),
                'accept' => __('workspaces.accept.deleting.action'),
            ],
            default => [
                ...InvitationCard::describe($invitation, $this->user),
                'leave' => __('workspaces.accept.ready.decline'),
            ],
        };
    }
}
