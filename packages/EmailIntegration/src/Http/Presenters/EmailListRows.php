<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Http\Presenters;

use App\Models\User;
use App\Support\CustomAttributes\PhoneValue;
use App\Support\PageLinks;
use Carbon\CarbonInterface;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;
use Relaticle\EmailIntegration\Data\EmailListState;
use Relaticle\EmailIntegration\Enums\EmailPageTab;
use Relaticle\EmailIntegration\Enums\EmailParticipantRole;
use Relaticle\EmailIntegration\Enums\EmailStatus;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Models\EmailParticipant;
use Relaticle\EmailIntegration\Models\EmailTemplate;
use Relaticle\EmailIntegration\Queries\ComposedEmailsQuery;
use Relaticle\EmailIntegration\Queries\EmailTemplatesQuery;

/**
 * The rows of the three lists on the email page, with what a wide screen and a phone each write in them.
 */
final readonly class EmailListRows
{
    private const int SHOWN_DRAFT_SUBJECT = 60;

    private const int SHOWN_DRAFT_TEXT = 90;

    private const int SHOWN_OUTBOX_SUBJECT = 50;

    private const int SHOWN_TEMPLATE_SUBJECT = 60;

    public function __construct(private ComposedEmailsQuery $emails, private EmailTemplatesQuery $templates) {}

    /**
     * @return array<string, mixed>
     */
    public function of(User $user, EmailPageTab $tab, EmailListState $state): array
    {
        $zone = $user->effectiveTimezone();

        return match ($tab) {
            EmailPageTab::DRAFTS => $this->page($this->emails->paginateDrafts($user, $state), fn (Email $draft): array => $this->draft($draft, $zone)),
            EmailPageTab::OUTBOX => $this->page($this->emails->paginateOutbox($user, $state), fn (Email $email): array => $this->outbox($email, $zone)),
            EmailPageTab::TEMPLATES => $this->page($this->templates->paginate($user, $state), fn (EmailTemplate $template): array => $this->template($user, $template, $zone)),
        };
    }

    /**
     * @template TRow of Email|EmailTemplate
     *
     * @param  LengthAwarePaginator<int, TRow>  $found
     * @param  callable(TRow): array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function page(LengthAwarePaginator $found, callable $row): array
    {
        return [...PageLinks::of($found), 'data' => array_map($row, $found->items())];
    }

    /**
     * @return array<string, mixed>
     */
    private function draft(Email $draft, string $zone): array
    {
        $text = Str::squish(html_entity_decode((string) $draft->snippet, ENT_QUOTES | ENT_HTML5, 'UTF-8'));

        return [
            'id' => $draft->getKey(),
            'subject' => Str::limit((string) $draft->subject, self::SHOWN_DRAFT_SUBJECT),
            'text' => Str::limit($text, self::SHOWN_DRAFT_TEXT),
            'to' => $this->recipients($draft, static fn (EmailParticipant $participant): string => $participant->name ?: $participant->email_address),
            'edited' => [
                'text' => $draft->updated_at?->diffForHumans(),
                'phone' => PhoneValue::date($draft, 'updated_at', null, $zone),
                'full' => $this->written($draft->updated_at, $zone, 'date_time'),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function outbox(Email $email, string $zone): array
    {
        $isQueued = $email->status === EmailStatus::QUEUED;

        return [
            'id' => $email->getKey(),
            'subject' => Str::limit((string) $email->subject, self::SHOWN_OUTBOX_SUBJECT),
            'recipients' => $this->recipients($email, static fn (EmailParticipant $participant): string => $participant->email_address),
            'status' => ['label' => $email->status->getLabel(), 'tone' => $email->status->getColor()],
            'type' => ['label' => $email->priority->getLabel(), 'tone' => $email->priority->getColor()],
            'scheduled' => [
                'text' => $this->written($email->scheduled_for, $zone, 'date_time'),
                'phone' => PhoneValue::date($email, 'scheduled_for', null, $zone),
                'value' => $email->scheduled_for?->isFuture() ? $email->scheduled_for->setTimezone($zone)->format('Y-m-d\TH:i') : null,
            ],
            'error' => $email->status === EmailStatus::FAILED ? $email->last_error : null,
            'can' => ['cancel' => $isQueued, 'reschedule' => $isQueued, 'retry' => $email->status === EmailStatus::FAILED],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function template(User $user, EmailTemplate $template, string $zone): array
    {
        return [
            'id' => $template->getKey(),
            'name' => $template->name,
            'subject' => Str::limit((string) $template->subject, self::SHOWN_TEMPLATE_SUBJECT),
            'isShared' => $template->is_shared,
            'creator' => $template->creator?->name,
            'created' => ['text' => $this->written($template->created_at, $zone, 'date'), 'phone' => PhoneValue::date($template, 'created_at', null, $zone)],
            'can' => ['update' => $user->can('update', $template), 'delete' => $user->can('delete', $template)],
        ];
    }

    /**
     * @param  callable(EmailParticipant): string  $name
     */
    private function recipients(Email $email, callable $name): string
    {
        return $email->participants->where('role', EmailParticipantRole::TO)->map($name)->implode(', ');
    }

    /**
     * @param  'date'|'date_time'  $format
     */
    private function written(?CarbonInterface $at, string $zone, string $format): ?string
    {
        return $at?->setTimezone($zone)->translatedFormat(__("formats.php.{$format}"));
    }
}
