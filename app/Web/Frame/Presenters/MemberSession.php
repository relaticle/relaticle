<?php

declare(strict_types=1);

namespace App\Web\Frame\Presenters;

use App\Enums\WorkspaceCapability;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Impersonation\Impersonator;
use App\Support\Words;
use Illuminate\Http\Request;

/**
 * What a signed-in member has to know on every page, with a frame around it or without.
 */
final readonly class MemberSession
{
    public function __construct(private Impersonator $impersonator) {}

    /**
     * @return array{impersonated: array{text: string, stopUrl: string}|null, deletion: array{text: string, canCancel: bool}|null, timezoneUrl: ?string}
     */
    public function props(Request $request, User $user, ?Workspace $workspace): array
    {
        return [
            'impersonated' => $this->impersonator->active($request) ? [
                'text' => __('filament/panel.impersonation.banner', ['name' => $user->name, 'email' => $user->email]),
                'stopUrl' => route('impersonation.stop'),
            ] : null,
            'deletion' => $workspace?->isScheduledForDeletion() === true ? [
                'text' => __('workspaces.deletion_banner.message', ['date' => $workspace->scheduled_deletion_at?->isoFormat('LL')]),
                'canCancel' => $user->hasWorkspaceCapability($workspace->getKey(), WorkspaceCapability::WorkspaceManage),
            ] : null,
            // A member who is about to go reaches no address but the one that keeps the account.
            'timezoneUrl' => $user->timezone === null && ! $user->isScheduledForDeletion() ? route('filament.app.timezone.sync') : null,
        ];
    }

    /**
     * @return array{ui: array<string, string>, failed: array<string, mixed>, invitation: array<string, string>, deletion: array<string, mixed>, impersonation: array<string, mixed>}
     */
    public function words(): array
    {
        return [
            'ui' => array_map(trans()->string(...), [
                'close' => 'Close',
                'cancel' => 'filament-actions::modal.actions.cancel.label',
                'confirm' => 'filament-actions::modal.actions.confirm.label',
            ]),
            'failed' => Words::of('filament/panel.page_failed'),
            'invitation' => ['joining_as' => __('workspaces.invitation.joining_as'), 'decline' => __('workspaces.pending_for_user.decline')],
            'deletion' => ['cancel' => __('workspaces.actions.cancel_deletion'), ...Words::of('workspaces.modals.cancel_deletion')],
            'impersonation' => Words::of('filament/panel.impersonation'),
        ];
    }
}
