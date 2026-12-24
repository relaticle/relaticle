<?php

declare(strict_types=1);

namespace App\Notifications\Auth;

use App\Filament\Pages\Security;
use App\Models\User;
use App\Models\UserSocialAccount;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Queue\Attributes\Backoff;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Support\Str;
use Laravel\Passkeys\Passkey;

#[Tries(3)]
#[Backoff(60, 300)]
final class PasswordChanged extends Notification implements ShouldQueueAfterCommit
{
    use Queueable;

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('mail.password_changed.subject'))
            ->markdown('mail.notifications.password-changed', [
                'email' => $notifiable->email,
                'waysIn' => array_filter([
                    __('profile.sections.sign_in_accounts.title') => $notifiable->socialAccounts
                        ->map(fn (UserSocialAccount $account): string => Str::squish($account->label()))
                        ->join(', '),
                    __('profile.sections.passkeys.title') => $notifiable->passkeys
                        ->map(fn (Passkey $passkey): string => Str::squish($passkey->name))
                        ->join(', '),
                ]),
                'securityUrl' => Security::urlFor($notifiable),
            ]);
    }
}
