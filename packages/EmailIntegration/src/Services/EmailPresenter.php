<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Services;

use App\Models\User;
use App\Support\IconPath;
use App\Support\Words;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Number;
use Relaticle\EmailIntegration\Enums\EmailParticipantRole;
use Relaticle\EmailIntegration\Enums\EmailPrivacyTier;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Models\EmailAccessRequest;
use Relaticle\EmailIntegration\Models\EmailAttachment;
use Relaticle\EmailIntegration\Models\EmailParticipant;

/**
 * What a reader sees of an email, for the Filament page and the React one.
 *
 * @phpstan-type Sender array{name: string, image: string|null}
 * @phpstan-type AccessLevel array{value: EmailPrivacyTier, label: string, description: string, icon: string}
 * @phpstan-type AccessForm array{owner: string, subject: string|null, context: string, levels: list<AccessLevel>}
 * @phpstan-type EmailRow array{
 *     id: string,
 *     sender: Sender,
 *     subject: string,
 *     people: string,
 *     snippet: string,
 *     isReply: bool,
 *     category: string|null,
 *     hasFiles: bool,
 *     time: string|null,
 *     fullTime: string|null,
 *     via: string|null,
 *     mailboxes: list<array{name: string, mailbox_email: string}>,
 *     canRead: bool,
 *     canAsk: bool,
 *     request: EmailAccessRequest|null,
 * }
 * @phpstan-type EmailPerson array{name: string|null, email: string|null}
 * @phpstan-type EmailFile array{name: string, size: string|null, url: string|null}
 * @phpstan-type EmailDetail array{
 *     id: string,
 *     sender: Sender,
 *     subject: string,
 *     snippet: string,
 *     isReply: bool,
 *     isInternal: bool,
 *     category: string|null,
 *     to: string|null,
 *     people: list<array{label: string, people: list<EmailPerson>}>,
 *     time: string|null,
 *     files: list<EmailFile>,
 *     html: string|null,
 *     text: string|null,
 * }
 */
final readonly class EmailPresenter
{
    private const int NAMES_IN_A_ROW = 4;

    /**
     * The words of the message a reader opens.
     *
     * @return array<string, array<string, mixed>>
     */
    public function words(): array
    {
        return [
            'emails' => Words::of('filament/pages/email-inbox'),
            'record_emails' => Words::of('filament/pages/record-emails'),
            'access_requests' => Words::of('filament/pages/email-access-requests.actions'),
            'composer' => Words::of('filament/emails/composer.actions'),
            'load_failed' => Words::of('filament/panel.tables.load_failed'),
        ];
    }

    /**
     * @return EmailRow
     */
    public function row(User $viewer, Email $email): array
    {
        $canRead = $viewer->can('viewBody', $email);
        $sentAt = $email->sentAtForViewer();
        $sender = $this->sender($email);
        $isInSeveral = count($email->accessMailboxes) > 1;

        return [
            'id' => $email->id,
            'sender' => $sender,
            'subject' => $this->subject($viewer, $email),
            'people' => $this->people($email) ?: $sender['name'],
            'snippet' => $canRead ? $this->snippet($email) : '',
            'isReply' => filled($email->in_reply_to),
            'category' => $canRead ? $email->categoryLabel()?->label : null,
            'hasFiles' => $email->has_attachments,
            'time' => $sentAt instanceof CarbonInterface ? $this->time($sentAt) : null,
            'fullTime' => $sentAt?->isoFormat('ll · LT'),
            'via' => $isInSeveral
                ? trans_choice('filament/pages/email-inbox.list_row.via_mailboxes', count($email->accessMailboxes), ['count' => count($email->accessMailboxes)])
                : $this->via($email),
            'mailboxes' => $isInSeveral ? $email->accessMailboxes : [],
            'canRead' => $canRead,
            'canAsk' => ! $canRead && $viewer->can('requestAccess', $email),
            'request' => $canRead ? null : $email->accessRequests->first(),
        ];
    }

    /**
     * @return EmailDetail
     */
    public function detail(User $viewer, Email $email): array
    {
        $canRead = $viewer->can('viewBody', $email);

        return [
            'id' => $email->id,
            'sender' => $this->sender($email, __('filament/pages/email-inbox.reader.unknown_sender')),
            'subject' => $this->subject($viewer, $email),
            'snippet' => $canRead ? $this->snippet($email) : '',
            'isReply' => filled($email->in_reply_to),
            'isInternal' => $email->is_internal && $viewer->can('share', $email),
            'category' => $email->categoryLabel()?->label,
            'to' => $this->to($email),
            'people' => $this->groups($email),
            'time' => $email->sentAtForViewer()?->isoFormat('ll · LT'),
            'files' => $canRead ? array_values($email->downloadAttachments()->map($this->file(...))->all()) : [],
            'html' => $canRead ? $email->sanitizedBodyHtml() : null,
            'text' => $canRead ? $email->body?->body_text : null,
        ];
    }

    /**
     * What a teammate may ask of the owner. A level the teammate already has is not offered.
     *
     * @return AccessForm
     */
    public function accessForm(User $viewer, Email $email): array
    {
        $email->loadMissing(['user', 'participants']);
        $seesSubject = $viewer->can('viewSubject', $email);

        return [
            'owner' => $this->owner($email),
            'subject' => $seesSubject ? $email->displaySubject() : null,
            'context' => $email->accessContext($viewer),
            'levels' => array_map(static fn (EmailPrivacyTier $tier): array => [
                'value' => $tier,
                'label' => __("filament/notifications/email-access-requested.level.{$tier->value}"),
                'description' => __("filament/pages/record-emails.fields.tier_requested.descriptions.{$tier->value}"),
                'icon' => IconPath::for($tier->getIcon()),
            ], $seesSubject ? [EmailPrivacyTier::FULL] : [EmailPrivacyTier::SUBJECT, EmailPrivacyTier::FULL]),
        ];
    }

    public function owner(Email $email): string
    {
        return $email->user?->name ?: $email->user?->email ?: __('filament/pages/email-inbox.pending_access.unknown_user');
    }

    /**
     * @return Sender
     */
    private function sender(Email $email, string $unknown = '?'): array
    {
        $from = $email->fromParticipant();

        return ['name' => $from?->name ?: $from?->email_address ?: $unknown, 'image' => $email->senderMemberAvatarUrl()];
    }

    private function subject(User $viewer, Email $email): string
    {
        return $viewer->can('viewSubject', $email)
            ? ($this->decode($email->subject) ?: __('filament/pages/email-inbox.subject.none'))
            : __('filament/pages/email-inbox.subject.hidden');
    }

    private function snippet(Email $email): string
    {
        return trim(preg_replace('/^\s*\S+@\S+\.\S+\s*/u', '', $this->decode($email->snippet)) ?? '');
    }

    private function decode(?string $text): string
    {
        return html_entity_decode((string) $text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    private function people(Email $email): string
    {
        return $email->participants->where('role', EmailParticipantRole::FROM)
            ->concat($email->toParticipants())
            ->map(static fn (EmailParticipant $participant): string => (string) ($participant->name ?: $participant->email_address))
            ->filter()
            ->unique()
            ->take(self::NAMES_IN_A_ROW)
            ->implode(', ');
    }

    private function time(CarbonInterface $sentAt): string
    {
        return match (true) {
            $sentAt->isToday() => $sentAt->isoFormat('LT'),
            $sentAt->isYesterday() => __('filament/pages/email-inbox.list_row.timestamp_yesterday', ['time' => $sentAt->isoFormat('LT')]),
            $sentAt->diffInDays() < 7 => $sentAt->isoFormat('ddd'),
            $sentAt->isCurrentYear() => $sentAt->isoFormat(__('formats.iso.date_without_year')),
            default => $sentAt->isoFormat('ll'),
        };
    }

    private function via(Email $email): ?string
    {
        $name = $email->mailboxViaName();

        return filled($name) ? (string) __('filament/pages/email-inbox.list_row.via', ['name' => $name]) : null;
    }

    private function to(Email $email): ?string
    {
        $recipients = $email->toParticipants()->concat($email->ccParticipants());

        if ($recipients->isEmpty()) {
            return null;
        }

        $first = $email->toParticipants()->first();
        $others = $recipients->count() - 1;

        return implode(' ', array_filter([
            __('filament/pages/email-inbox.recipients.to'),
            $first?->email_address ?: $first?->name,
            $others > 0 ? trans_choice('filament/pages/email-inbox.recipients.more', $others, ['count' => $others]) : null,
        ]));
    }

    /**
     * @return list<array{label: string, people: list<EmailPerson>}>
     */
    private function groups(Email $email): array
    {
        $groups = [
            ['label' => __('filament/pages/email-inbox.recipients.from'), 'people' => $this->persons(collect([$email->fromParticipant()])->filter())],
            ['label' => __('filament/pages/email-inbox.recipients.to_heading'), 'people' => $this->persons($email->toParticipants())],
            ['label' => __('filament/pages/email-inbox.recipients.cc_heading'), 'people' => $this->persons($email->ccParticipants())],
        ];

        return array_values(array_filter($groups, static fn (array $group): bool => $group['people'] !== []));
    }

    /**
     * @param  Collection<int, EmailParticipant>  $participants
     * @return list<EmailPerson>
     */
    private function persons(Collection $participants): array
    {
        return array_values($participants
            ->map(static function (EmailParticipant $participant): array {
                $email = filled($participant->email_address) ? $participant->email_address : null;
                $name = trim((string) $participant->name);

                return ['name' => $name !== '' && strcasecmp($name, (string) $email) !== 0 ? $name : null, 'email' => $email];
            })
            ->reject(static fn (array $person): bool => $person === ['name' => null, 'email' => null])
            ->all());
    }

    /**
     * @return EmailFile
     */
    private function file(EmailAttachment $attachment): array
    {
        $isReady = filled($attachment->provider_attachment_id) || filled($attachment->storage_path);

        return [
            'name' => $attachment->filename ?? __('filament/pages/email-inbox.reader.attachments.unnamed'),
            'size' => $isReady ? Number::fileSize($attachment->size ?? 0, precision: 0) : null,
            'url' => $isReady ? route('email-attachments.download', $attachment->getKey()) : null,
        ];
    }
}
