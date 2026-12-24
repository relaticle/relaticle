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

#[Tries(3)]
#[Backoff(60, 300)]
final class PasswordChanged extends Notification implements ShouldQueueAfterCommit
{
    use Queueable;

    /**
     * @param  array<int, string>  $signInAccounts
     * @param  array<int, string>  $passkeys
     */
    public function __construct(
        private readonly array $signInAccounts,
        private readonly array $passkeys,
    ) {}

    public static function for(User $user): self
    {
        return new self(
            $user->socialAccounts()->available()->oldest()->get()
                ->map(fn (UserSocialAccount $account): string => $account->provider()->label().($account->email === null ? '' : " ({$account->email})"))
                ->all(),
            $user->passkeys()->oldest()->pluck('name')->all(),
        );
    }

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
                    __('profile.sections.sign_in_accounts.title') => Str::squish(implode(', ', $this->signInAccounts)),
                    __('profile.sections.passkeys.title') => Str::squish(implode(', ', $this->passkeys)),
                ]),
                'securityUrl' => Security::urlFor($notifiable),
            ]);
    }
}
