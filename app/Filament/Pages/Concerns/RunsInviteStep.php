<?php

declare(strict_types=1);

namespace App\Filament\Pages\Concerns;

use App\Domain\Onboarding\Actions\FinishWorkspaceSetup;
use App\Domain\Workspaces\Rules\SendableInvitations;
use App\Enums\WorkspaceRole;
use App\Support\EmailAddress;
use App\Support\Workspaces\RoleOptions;
use App\Web\Onboarding\Support\SetupLanding;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Flex;
use Filament\Schemas\Schema;
use Filament\Support\Enums\VerticalAlignment;

trait RunsInviteStep
{
    public function finish(): void
    {
        $state = $this->inviteForm()->getState();

        $notices = resolve(FinishWorkspaceSetup::class)->execute(
            $this->authUser(),
            $this->workspace,
            EmailAddress::listIn((string) ($state['emails'] ?? '')),
            (string) ($state['role'] ?? WorkspaceRole::Member->value),
        );

        if ($notices === null) {
            $this->redirectTo(self::getUrl(['tenant' => $this->workspace]));

            return;
        }

        foreach ($notices as $notice) {
            Notification::make()->title($notice->title)->body($notice->body)->status($notice->status)->send();
        }

        // Full page load: the panel's sidebar store initialises only on a page's first load.
        $this->redirect(SetupLanding::of($this->workspace));
    }

    private function inviteForm(): Schema
    {
        return Schema::make($this)->components($this->inviteComponents())->statePath('data');
    }

    /**
     * @return array<Component>
     */
    private function inviteComponents(): array
    {
        $assignableRoles = fn (): array => RoleOptions::assignable($this->authUser(), $this->workspace);

        return [
            Flex::make([
                TextInput::make('emails')
                    ->label(__('filament/pages/workspaces.setup_workspace.invite.emails_label'))
                    ->placeholder(__('filament/pages/workspaces.setup_workspace.invite.emails_placeholder'))
                    ->rules(fn (): array => [new SendableInvitations($this->authUser())]),
                Select::make('role')
                    ->label(__('workspaces.form.invite_as.label'))
                    ->options($assignableRoles)
                    ->in(fn (): array => array_keys($assignableRoles()))
                    ->default(WorkspaceRole::Member->value)
                    ->native(false)
                    ->selectablePlaceholder(false)
                    ->grow(false),
            ])->from('sm')->verticalAlignment(VerticalAlignment::Start)->extraAttributes(['class' => 'gap-3']),
        ];
    }
}
