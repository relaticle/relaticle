<?php

declare(strict_types=1);

namespace App\Livewire\App\Workspaces\Concerns;

use App\Actions\Workspace\SendWorkspaceInvitations;
use App\Data\Notice;
use Filament\Notifications\Notification;

trait SendsWorkspaceInvitations
{
    /**
     * @param  list<string>  $emails
     */
    private function sendInvitations(array $emails, string $role): void
    {
        $notices = resolve(SendWorkspaceInvitations::class)->execute($this->authUser(), $this->workspace, $emails, $role);

        foreach ($notices as $notice) {
            Notification::make()->title($notice->title)->body($notice->body)->status($notice->status)->send();
        }

        if (array_any($notices, static fn (Notice $notice): bool => $notice->status === 'success')) {
            $this->dispatch('workspaceInvitationSent');
        }
    }
}
