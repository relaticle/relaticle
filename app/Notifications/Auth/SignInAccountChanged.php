<?php

declare(strict_types=1);

namespace App\Notifications\Auth;

use App\Enums\SocialiteProvider;
use App\Filament\Pages\Security;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Queue\Attributes\Backoff;
use Illuminate\Queue\Attributes\Tries;

#[Tries(3)]
#[Backoff(60, 300)]
final class SignInAccountChanged extends Notification implements ShouldQueueAfterCommit
{
    use Queueable;

    public function __construct(
        private readonly SocialiteProvider $provider,
        private readonly ?string $email,
        private readonly bool $connected,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $copy = $this->connected ? 'mail.sign_in_account_connected' : 'mail.sign_in_account_disconnected';
        $workspace = $notifiable->currentWorkspace;

        return (new MailMessage)
            ->subject(__("{$copy}.subject", ['provider' => $this->provider->label()]))
            ->markdown('mail.notifications.sign-in-account-changed', [
                'copy' => $copy,
                'provider' => $this->provider->label(),
                'account' => $this->email ?? $this->provider->label(),
                'securityUrl' => $workspace === null
                    ? url()->getAppUrl()
                    : Security::getUrl(['tenant' => $workspace], panel: 'app'),
            ]);
    }
}
