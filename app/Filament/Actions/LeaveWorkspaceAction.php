<?php

declare(strict_types=1);

namespace App\Filament\Actions;

use App\Actions\Jetstream\RemoveWorkspaceMember;
use App\Features\EmailIntegration;
use App\Models\User;
use App\Models\Workspace;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Illuminate\Validation\ValidationException;
use Laravel\Pennant\Feature;

final class LeaveWorkspaceAction extends Action
{
    public static function getDefaultName(): string
    {
        return 'leaveWorkspace';
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->label(__('workspaces.actions.leave_workspace'))
            ->icon('lucide-log-out')
            ->color('danger')
            ->modalDescription(fn (): string => Feature::active(EmailIntegration::class)
                ? __('workspaces.modals.leave_workspace.mailbox_notice')
                : __('workspaces.modals.leave_workspace.notice'))
            ->requiresConfirmation()
            ->action(function (): void {
                $user = auth()->user();
                $workspace = Filament::getTenant();

                if (! $user instanceof User || ! $workspace instanceof Workspace) {
                    return;
                }

                try {
                    resolve(RemoveWorkspaceMember::class)->remove($user, $workspace, $user);
                    Notification::make()->title(__('workspaces.notifications.leave_workspace.success'))->success()->send();
                    $this->redirect(Filament::getHomeUrl());
                } catch (ValidationException $exception) {
                    Notification::make()->title($exception->validator->errors()->first())->danger()->send();
                }
            });
    }
}
