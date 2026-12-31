<?php

declare(strict_types=1);

namespace App\Filament\Pages\Auth;

use App\Domain\Auth\Actions\SendPasswordResetLink;
use App\Domain\Auth\Exceptions\TooManyAttempts;
use App\Support\Auth\AuthenticationSession;
use App\Support\EmailAddress;
use App\Web\Auth\Controllers\PasswordResetLinkController;
use DanHarrin\LivewireRateLimiting\Exceptions\TooManyRequestsException;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Components\RenderHook;
use Filament\Schemas\Schema;
use Filament\Support\Components\Attributes\Exposed;
use Filament\Support\Enums\Size;
use Filament\Support\Enums\Width;
use Filament\View\PanelsRenderHook;
use Illuminate\Routing\Attributes\Controllers\Middleware;
use Illuminate\Support\Facades\Password;
use Livewire\Attributes\Locked;
use Override;

#[Middleware('react.pages:'.PasswordResetLinkController::class.',create')]
final class RequestPasswordReset extends \Filament\Auth\Pages\PasswordReset\RequestPasswordReset
{
    #[Locked]
    public ?string $sentTo = null;

    public function mount(): void
    {
        parent::mount();

        $this->form->fill(['email' => AuthenticationSession::signInEmail()]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema
            ->components([
                Html::make(fn (): string => view('filament.auth.reset-sent', ['email' => $this->sentTo])->render())
                    ->visible(fn (): bool => $this->sentTo !== null),
                RenderHook::make(PanelsRenderHook::AUTH_PASSWORD_RESET_REQUEST_FORM_BEFORE),
                $this->getFormContentComponent(),
                RenderHook::make(PanelsRenderHook::AUTH_PASSWORD_RESET_REQUEST_FORM_AFTER),
            ]);
    }

    public function getMaxWidth(): Width
    {
        return Width::Medium;
    }

    public function hasLogo(): bool
    {
        return false;
    }

    protected function getEmailFormComponent(): TextInput
    {
        return TextInput::make('email')
            ->label(__('filament-panels::auth/pages/password-reset/request-password-reset.form.email.label'))
            ->hiddenLabel()
            ->placeholder(__('auth.login.email_placeholder'))
            ->email()
            ->required()
            ->autocomplete()
            ->autofocus()
            ->dehydrateStateUsing(fn (?string $state): string => EmailAddress::canonicalize((string) $state));
    }

    #[Exposed]
    #[Override]
    public function request(): void
    {
        $data = $this->form->getState();

        try {
            resolve(SendPasswordResetLink::class)->execute((string) $data['email'], (string) request()->ip());
        } catch (TooManyAttempts $exception) {
            $this->getRateLimitedNotification(new TooManyRequestsException(self::class, 'request', request()->ip(), $exception->seconds))?->send();

            return;
        }

        $this->getSentNotification(Password::RESET_LINK_SENT)?->send();

        $this->form->fill();
    }

    protected function getSentNotification(string $status): ?Notification
    {
        $this->sentTo = EmailAddress::canonicalize((string) ($this->data['email'] ?? ''));

        return parent::getSentNotification($status);
    }

    protected function getRequestFormAction(): Action
    {
        return parent::getRequestFormAction()
            ->size(Size::Medium);
    }
}
