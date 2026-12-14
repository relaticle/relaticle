<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Notifications;

use App\Enums\Notifications\NotificationReason;
use App\Enums\Notifications\NotificationType;
use App\Filament\Pages\Dashboard;
use App\Models\Notification as NotificationRow;
use App\Models\User;
use App\Models\Workspace;
use App\Notifications\InboxNotification;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Notifications\Messages\MailMessage;
use Relaticle\EmailIntegration\EmailIntegrationServiceProvider;
use Relaticle\EmailIntegration\Models\EmailAccessRequest;
use Relaticle\EmailIntegration\Support\MarkdownText;

final class EmailAccessRequestedNotification extends InboxNotification
{
    private const string LANG = 'filament/notifications/email-access-requested';

    public function __construct(public readonly EmailAccessRequest $request) {}

    public static function presentingRelations(): array
    {
        return ['email.participants'];
    }

    public function workspace(): Workspace
    {
        return $this->request->workspace ?? $this->request->emailIncludingHidden->workspace;
    }

    public function subject(): EmailAccessRequest
    {
        return $this->request;
    }

    public function actor(): User
    {
        return $this->request->requester;
    }

    public function reason(): NotificationReason
    {
        return NotificationReason::Requested;
    }

    public function preference(): NotificationType
    {
        return NotificationType::EmailAccess;
    }

    public function shouldSend(User $notifiable, string $channel): bool
    {
        if (! $this->request->isOpen() || $this->request->email === null || $notifiable->cannot('viewBody', $this->request->email)) {
            return false;
        }

        return parent::shouldSend($notifiable, $channel);
    }

    /** @return array<string, mixed> */
    public function facts(): array
    {
        return [
            'email_subject' => $this->request->emailIncludingHidden->subject,
            'email_id' => $this->request->email_id,
        ];
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $email = $this->request->email;
        $requesterName = $this->request->requester->name;

        return (new MailMessage)
            ->subject(__(self::LANG.'.mail.subject', ['name' => $requesterName]))
            ->line(__(self::LANG.'.mail.line', ['name' => MarkdownText::escape($requesterName)]))
            ->line($this->request->accessLabel())
            ->line(__(self::LANG.'.mail.subject_line', [
                'subject' => MarkdownText::escape($email->displaySubject()),
            ]))
            ->line(MarkdownText::escape($email->accessContext($notifiable)))
            ->action(
                __(self::LANG.'.mail.action'),
                Dashboard::getUrl(['reviewEmail' => $this->request->id], panel: 'app', tenant: $email->workspace),
            );
    }

    public static function present(NotificationRow $row): FilamentNotification
    {
        $request = $row->subject;
        $viewer = auth()->user();
        $email = $request instanceof EmailAccessRequest ? $request->email : null;
        $requesterName = $row->actor?->name;

        return FilamentNotification::make((string) $row->getKey())
            ->title($requesterName === null
                ? __('filament/notifications/email-access-requested.title_without_requester')
                : __('filament/notifications/email-access-requested.title', ['name' => e($requesterName)]))
            ->body(EmailIntegrationServiceProvider::enabled() && $email !== null && $viewer instanceof User && $viewer->can('viewSubject', $email)
                ? e($email->displaySubject())
                : __('filament/notifications/email-access-responded.unavailable'));
    }
}
