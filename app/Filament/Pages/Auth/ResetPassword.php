<?php

declare(strict_types=1);

namespace App\Filament\Pages\Auth;

use App\Domain\Auth\Actions\ResetPassword as ResetPasswordAction;
use App\Domain\Auth\Exceptions\TooManyAttempts;
use App\Web\Auth\Controllers\NewPasswordController;
use DanHarrin\LivewireRateLimiting\Exceptions\TooManyRequestsException;
use Filament\Actions\Action;
use Filament\Auth\Http\Responses\Contracts\PasswordResetResponse;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Components\Attributes\Exposed;
use Filament\Support\Enums\Size;
use Filament\Support\Enums\Width;
use Illuminate\Routing\Attributes\Controllers\Middleware;
use Illuminate\Support\Facades\Password;
use Override;

#[Middleware('react.pages:'.NewPasswordController::class.',create')]
final class ResetPassword extends \Filament\Auth\Pages\PasswordReset\ResetPassword
{
    public function getMaxWidth(): Width
    {
        return Width::Medium;
    }

    public function hasLogo(): bool
    {
        return false;
    }

    #[Exposed]
    #[Override]
    public function resetPassword(): ?PasswordResetResponse
    {
        $data = $this->form->getState();

        try {
            $status = resolve(ResetPasswordAction::class)->execute(
                (string) $this->email,
                (string) $this->token,
                (string) $data['password'],
                (string) request()->ip(),
            );
        } catch (TooManyAttempts $exception) {
            $this->getRateLimitedNotification(new TooManyRequestsException(self::class, 'resetPassword', request()->ip(), $exception->seconds))?->send();

            return null;
        }

        if ($status !== Password::PASSWORD_RESET) {
            Notification::make()->title(__($status))->danger()->send();

            return null;
        }

        Notification::make()->title(__($status))->success()->send();

        return resolve(PasswordResetResponse::class);
    }

    protected function getPasswordFormComponent(): TextInput
    {
        $component = parent::getPasswordFormComponent();
        assert($component instanceof TextInput);

        return $component
            ->markAsRequired(false)
            ->helperText(__('auth.login.password_helper'));
    }

    protected function getPasswordConfirmationFormComponent(): TextInput
    {
        $component = parent::getPasswordConfirmationFormComponent();
        assert($component instanceof TextInput);

        return $component->markAsRequired(false);
    }

    public function getResetPasswordFormAction(): Action
    {
        return parent::getResetPasswordFormAction()
            ->size(Size::Medium);
    }
}
