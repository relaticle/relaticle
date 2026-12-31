<?php

declare(strict_types=1);

namespace App\Filament\Pages\Auth;

use App\Domain\Auth\Actions\ResendVerificationEmail;
use App\Domain\Auth\Exceptions\TooManyAttempts;
use App\Models\User;
use App\Web\Auth\Controllers\EmailVerificationController;
use DanHarrin\LivewireRateLimiting\Exceptions\TooManyRequestsException;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Size;
use Filament\Support\Enums\Width;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Routing\Attributes\Controllers\Middleware;
use Livewire\Attributes\Locked;

/**
 * @property-read Action $resendNotificationAction
 * @property-read Action $signOutAction
 */
#[Middleware('react.pages:'.EmailVerificationController::class.',show')]
final class EmailVerificationPrompt extends \Filament\Auth\Pages\EmailVerification\EmailVerificationPrompt
{
    /**
     * Seconds left before another verification email may be sent. Kept on the
     * server so the countdown survives a reload instead of restarting at zero.
     */
    #[Locked]
    public int $resendCooldownSeconds = 0;

    public function getMaxWidth(): Width
    {
        return Width::Medium;
    }

    public function hasLogo(): bool
    {
        return false;
    }

    public function getHeading(): string|Htmlable|null
    {
        return null;
    }

    public function dehydrate(): void
    {
        $this->resendCooldownSeconds = $this->getResendCooldownSeconds();
    }

    public function getResendCooldownSeconds(): int
    {
        $user = $this->getVerifiable();

        return $user instanceof User ? $user->verificationEmailCooldown() : 0;
    }

    public function content(Schema $schema): Schema
    {
        return $schema
            ->components([
                Html::make(fn (): string => view('filament.auth.email-verification-prompt', [
                    'email' => $this->getVerifiable()->getEmailForVerification(),
                    'resendAction' => $this->resendNotificationAction,
                    'signOutAction' => $this->signOutAction,
                    'cooldownSeconds' => $this->getResendCooldownSeconds(),
                ])->render()),
            ]);
    }

    public function resendNotificationAction(): Action
    {
        return parent::resendNotificationAction()
            ->label(__('auth.verify_email.resend'))
            ->action($this->resend(...))
            ->color('gray')
            ->button()
            ->size(Size::Medium)
            ->extraAttributes(['class' => 'w-full justify-center']);
    }

    public function signOutAction(): Action
    {
        return Action::make('signOut')
            ->label(__('auth.verify_email.sign_out'))
            ->color('gray')
            ->link()
            ->size(Size::Small)
            ->url(Filament::getLogoutUrl())
            ->postToUrl();
    }

    private function resend(): void
    {
        /** @var User $user */
        $user = $this->getVerifiable();

        try {
            $isSent = resolve(ResendVerificationEmail::class)->execute($user, (string) request()->ip());
        } catch (TooManyAttempts $exception) {
            $this->getRateLimitedNotification(new TooManyRequestsException(self::class, 'resendNotification', request()->ip(), $exception->seconds))?->send();

            return;
        }

        if (! $isSent) {
            $this->redirectIntended(Filament::getUrl());

            return;
        }

        Notification::make()
            ->title(__('filament-panels::auth/pages/email-verification/email-verification-prompt.notifications.notification_resent.title'))
            ->success()
            ->send();
    }
}
