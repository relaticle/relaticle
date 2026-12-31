<?php

declare(strict_types=1);

namespace App\Livewire\App\Profile;

use App\Actions\Profile\DestroyOtherBrowserSessions;
use App\Domain\Account\Queries\BrowserSessionsQuery;
use App\Filament\Actions\ConfirmIdentityAction;
use App\Livewire\BaseLivewireComponent;
use App\Support\Auth\AuthenticationSession;
use App\Support\Auth\IdentityConfirmation;
use Filament\Forms\Components\ViewField;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Session;

final class LogoutOtherBrowserSessions extends BaseLivewireComponent
{
    public function form(Schema $schema): Schema
    {
        return $schema
            ->schema([
                Section::make(__('profile.sections.browser_sessions.title'))
                    ->description(__('profile.sections.browser_sessions.description'))
                    ->schema([
                        ViewField::make('browserSessions')
                            ->label(__('profile.sections.browser_sessions.title'))
                            ->hiddenLabel()
                            ->view('components.browser-sessions')
                            ->viewData(['sessions' => resolve(BrowserSessionsQuery::class)->of($this->authUser(), Session::getId())]),
                        Actions::make([
                            $this->deleteBrowserSessionsAction(),
                        ]),
                    ]),
            ]);
    }

    public function deleteBrowserSessionsAction(): ConfirmIdentityAction
    {
        return ConfirmIdentityAction::make('deleteBrowserSessions')
            ->label(__('profile.actions.log_out_other_browsers'))
            ->resumable()
            ->modalHeading(__('profile.modals.log_out_other_browsers.title'))
            ->modalDescription(__('profile.modals.log_out_other_browsers.description'))
            ->modalSubmitActionLabel(__('profile.actions.log_out_other_browsers'))
            ->modalCancelAction(false)
            ->confirmedUsing(fn () => $this->logoutOtherBrowserSessions());
    }

    public function logoutOtherBrowserSessions(): void
    {
        $user = $this->authUser();

        if (! IdentityConfirmation::satisfied()) {
            $this->notifyIdentityConfirmationFailed();

            return;
        }

        $endedOtherSessions = resolve(DestroyOtherBrowserSessions::class)->execute($user, Session::getId());

        AuthenticationSession::keepAfterPasswordChange($user);

        $this->sendNotification($endedOtherSessions
            ? __('profile.notifications.logged_out_other_sessions.success')
            : __('profile.notifications.logged_out_other_sessions.remembered_only', ['minutes' => config('session.lifetime')]));
    }

    public function render(): View
    {
        return view('livewire.app.profile.logout-other-browser-sessions');
    }
}
