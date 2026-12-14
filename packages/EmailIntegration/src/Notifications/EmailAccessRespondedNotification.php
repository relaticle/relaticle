<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Notifications;

use App\Enums\Notifications\NotificationReason;
use App\Enums\Notifications\NotificationType;
use App\Models\Notification as NotificationRow;
use App\Models\User;
use App\Models\Workspace;
use App\Notifications\InboxNotification;
use Filament\Actions\Action;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Notifications\Messages\MailMessage;
use Relaticle\EmailIntegration\EmailIntegrationServiceProvider;
use Relaticle\EmailIntegration\Enums\EmailAccessRequestStatus;
use Relaticle\EmailIntegration\Filament\Pages\EmailAccessRequestsPage;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Models\EmailAccessRequest;
use Relaticle\EmailIntegration\Support\MarkdownText;

final class EmailAccessRespondedNotification extends InboxNotification
{
    private const string LANG = 'filament/notifications/email-access-responded';

    public function __construct(public readonly EmailAccessRequest $request) {}

    public static function presentingRelations(): array
    {
        return ['email.participants', 'email.shares', 'email.accessRequests'];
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
        return $this->request->owner;
    }

    public function reason(): NotificationReason
    {
        return NotificationReason::Requested;
    }

    public function preference(): NotificationType
    {
        return NotificationType::EmailAccess;
    }

    /** @return array<string, mixed> */
    public function facts(): array
    {
        return ['outcome' => $this->request->status->value];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $outcome = $this->request->status->value;
        $email = $this->request->email()->first();
        $ownerName = $this->request->owner->name;

        $mail = (new MailMessage)
            ->subject(__(self::LANG.".{$outcome}.title"))
            ->line(__(self::LANG.".summary.{$outcome}.{$this->request->tier_requested}", ['owner' => MarkdownText::escape($ownerName)]));

        if ($email === null || $notifiable->cannot('view', $email)) {
            return $mail->line(__(self::LANG.'.unavailable'))
                ->action(__(self::LANG.'.view_request'), EmailAccessRequestsPage::sentUrl($this->workspace(), $this->request->id));
        }

        if ($notifiable->can('viewSubject', $email)) {
            $mail->line(__(self::LANG.'.mail.subject_line', [
                'subject' => MarkdownText::escape($email->displaySubject()),
            ]));
        }

        $mail->line(MarkdownText::escape($email->accessContext($notifiable)));

        if ($this->request->status === EmailAccessRequestStatus::APPROVED && $this->request->requiresReview() && $notifiable->can('viewBody', $email)) {
            return $mail->action(__(self::LANG.'.mail.action_view'), $email->appUrl(openReader: true));
        }

        return $mail->action(__(self::LANG.'.view_request'), EmailAccessRequestsPage::sentUrl($this->workspace(), $this->request->id));
    }

    public static function present(NotificationRow $row): FilamentNotification
    {
        $outcome = self::outcomeOf($row);
        $ownerName = $row->actor?->name;

        $notification = FilamentNotification::make((string) $row->getKey())
            ->title(__(self::LANG.".{$outcome->value}.title"))
            ->body($ownerName === null
                ? __(self::LANG.".{$outcome->value}.body_without_owner")
                : __(self::LANG.".{$outcome->value}.body", ['owner' => e($ownerName)]));

        match ($outcome) {
            EmailAccessRequestStatus::APPROVED => $notification->success()->icon('lucide-circle-check'),
            EmailAccessRequestStatus::EXPIRED => $notification->color('gray')->icon('lucide-clock'),
            default => $notification->danger()->icon('lucide-circle-x'),
        };

        $request = $row->subject;
        $viewer = auth()->user();
        if (! $request instanceof EmailAccessRequest || ! $viewer instanceof User || $viewer->getKey() !== $request->requester_id) {
            return $notification;
        }

        if ($ownerName !== null) {
            $notification->title(__(self::LANG.".summary.{$outcome->value}.{$request->tier_requested}", ['owner' => e($ownerName)]));
        }

        $email = $request->email;
        if (! EmailIntegrationServiceProvider::enabled() || ! $email instanceof Email || $viewer->cannot('view', $email)) {
            return $notification->body(__(self::LANG.'.unavailable'));
        }

        $canRead = $viewer->can('viewBody', $email);
        $canSeeSubject = $viewer->can('viewSubject', $email);
        $approved = $outcome === EmailAccessRequestStatus::APPROVED;
        $changed = $approved && ($request->requiresReview() ? ! $canRead : ! $canSeeSubject);
        $notification->body(collect([
            $changed ? __(self::LANG.'.changed') : null,
            $canSeeSubject ? e($email->displaySubject()) : null,
            e($email->accessContext($viewer)),
        ])->filter()->implode('<br>'));

        if ($approved && $request->requiresReview() && $canRead) {
            return $notification->actions([Action::make('viewEmail')->label(__(self::LANG.'.mail.action_view'))
                ->dispatch('open-email-from-access-request', ['emailId' => $email->id])]);
        }

        if ($outcome === EmailAccessRequestStatus::EXPIRED && $viewer->can('requestAccess', $email)
            && ! $email->accessRequests->contains(fn (EmailAccessRequest $other): bool => $other->requester_id === $viewer->id && $other->isOpen())) {
            return $notification->actions([Action::make('requestAgain')->label(__(self::LANG.'.retry'))
                ->dispatch('request-email-access', ['emailId' => $email->id])]);
        }

        return $notification->actions([Action::make('viewRequest')->label(__(self::LANG.'.view_request'))
            ->url(EmailAccessRequestsPage::sentUrl($row->workspace, $request->id))]);
    }

    private static function outcomeOf(NotificationRow $row): EmailAccessRequestStatus
    {
        $stored = data_get($row->data, 'outcome');
        $outcome = is_string($stored) ? EmailAccessRequestStatus::tryFrom($stored) : null;

        if ($outcome instanceof EmailAccessRequestStatus) {
            return $outcome;
        }

        return data_get($row->data, 'approved') === true
            ? EmailAccessRequestStatus::APPROVED
            : EmailAccessRequestStatus::DENIED;
    }
}
