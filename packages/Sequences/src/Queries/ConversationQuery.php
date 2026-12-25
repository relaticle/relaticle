<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Queries;

use App\Models\Scopes\WorkspaceScope;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Collection;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Models\Scopes\ActiveAccountScope;
use Relaticle\EmailIntegration\Queries\VisibleEmailsQuery;
use Relaticle\EmailIntegration\Services\MicrosoftGraphMailService;
use Relaticle\Sequences\Data\PreparedStep;
use Relaticle\Sequences\Data\Step;
use Relaticle\Sequences\Exceptions\DeliveryWaiting;
use Relaticle\Sequences\Execution\Models\RunEvent;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Models\RunMessage;
use Relaticle\Sequences\Models\SequenceMessage;

final readonly class ConversationQuery
{
    public const string WAIT = 'conversation';

    private const string ANSWERED = 'answeredEmails';

    /** Outlook names the conversation of a sent email with a later sync. An email that would answer it waits this long at most. */
    private const int NAMED_WITHIN_HOURS = 24;

    public function __construct(private VisibleEmailsQuery $emails) {}

    /**
     * Decides whether an email answers an earlier email of its run or starts a new conversation.
     *
     * @param  list<Step>  $steps
     *
     * @throws DeliveryWaiting while the email it would answer has no conversation yet
     */
    public function continued(User $owner, Enrollment $enrollment, array $steps, ConnectedAccount $mailbox, PreparedStep $prepared): PreparedStep
    {
        $earlier = $this->earlier($enrollment, $steps, $prepared->stepId);
        $own = $earlier->where('connected_account_id', $mailbox->id);
        $newest = $own->first();
        $limit = $newest?->sent_at?->toImmutable()->addHours(self::NAMED_WITHIN_HOURS);
        if ($newest instanceof Email && ! $this->isNamed($newest) && $limit?->isFuture()) {
            throw new DeliveryWaiting(self::WAIT, SequenceMessage::recheckAt()->min($limit));
        }
        $target = $own->first(fn (Email $email): bool => $this->answerable($owner, $email));

        return match (true) {
            $target instanceof Email => $prepared->answering($target->id, trim((string) $target->subject)),
            $newest instanceof Email && ! $this->isNamed($newest) => $prepared->opening(PreparedStep::NEW_UNNAMED),
            default => $prepared->opening($this->hasSent($enrollment) ? PreparedStep::NEW_UNAVAILABLE : null),
        };
    }

    // The choice was made once. Mail that is linked afterwards never moves a prepared text to another conversation.
    public function stillAnswers(User $owner, ConnectedAccount $mailbox, PreparedStep $prepared): bool
    {
        $answered = $prepared->replyTo === null ? null : Email::query()->where('connected_account_id', $mailbox->id)->find($prepared->replyTo);

        return $prepared->replyTo === null || ($answered instanceof Email && $this->answerable($owner, $answered));
    }

    // The stored email goes to the conversation that was prepared, and to none when a new one was.
    public function carries(Email $email, PreparedStep $prepared): bool
    {
        return $this->headers($prepared) === ['thread_id' => $email->thread_id, 'in_reply_to' => $email->in_reply_to];
    }

    /** @return array{thread_id: ?string, in_reply_to: ?string}|null null when the email it answers is gone */
    public function headers(PreparedStep $prepared): ?array
    {
        if ($prepared->replyTo === null) {
            return ['thread_id' => null, 'in_reply_to' => null];
        }

        $answered = Email::query()->find($prepared->replyTo);

        return $answered instanceof Email ? ['thread_id' => $answered->thread_id, 'in_reply_to' => $answered->rfc_message_id] : null;
    }

    // The subject of an email a person sent by hand stays with the people who may see that email.
    public function shown(User $viewer, PreparedStep $prepared, ?Enrollment $row = null): PreparedStep
    {
        if (! $prepared->borrowed) {
            return $prepared;
        }
        $answered = $row?->relationLoaded(self::ANSWERED) ? $row->getRelation(self::ANSWERED)->get($prepared->replyTo) : $this->answered($viewer, [$prepared->replyTo])->first();

        return $answered instanceof Email && $viewer->can('viewSubject', $answered) ? $prepared : $prepared->withSubject(__('sequences::progress.subject_hidden'));
    }

    /**
     * Loads what shown() reads for a page of runs at once.
     *
     * @param  array<int, Enrollment>  $rows
     */
    public function loadAnswered(User $viewer, array $rows): void
    {
        $borrowed = array_merge(...array_map(static fn (Enrollment $row): array => array_filter($row->prepared ?? [], static fn (array $step): bool => $step['borrowed'] ?? false), $rows));
        $answered = $borrowed === [] ? new Collection : $this->answered($viewer, array_column($borrowed, 'reply_to'));
        foreach ($rows as $row) {
            $row->setRelation(self::ANSWERED, $answered);
        }
    }

    /**
     * @param  list<?string>  $ids
     * @return Collection<string, Email>
     */
    private function answered(User $viewer, array $ids): Collection
    {
        return Email::query()->where('workspace_id', $viewer->current_workspace_id)->with(['participants', 'shares'])->findMany($ids)->keyBy('id')->toBase();
    }

    /**
     * @param  list<Step>  $steps
     * @return Collection<int, Email> the email that did each earlier email step of the run, the newest first
     */
    private function earlier(Enrollment $enrollment, array $steps, string $stepId): Collection
    {
        $links = RunMessage::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $enrollment->workspace_id)->where('run_id', $enrollment->run_id)
            ->with(['email' => static fn (BelongsTo $email): Builder => $email->getQuery()->withoutGlobalScopes([ActiveAccountScope::class, SoftDeletingScope::class])])->get();
        $events = RunEvent::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $enrollment->workspace_id)->where('run_id', $enrollment->run_id)
            ->whereIn('reason', ['opened', 'sent'])->oldest('occurred_at')->orderBy('id')->get();
        $emails = array_values(array_filter($steps, static fn (Step $step): bool => $step->kind === 'email'));
        $done = [];
        foreach (array_slice($emails, 0, (int) array_search($stepId, array_column($emails, 'id'), true)) as $index => $step) {
            $done[] = $links->first(static fn (RunMessage $link): bool => $link->source === RunMessage::SENT && $link->step_id === $step->id)->email
                ?? $this->byHand($enrollment, $links, $events, $step->id, $emails[$index + 1]->id);
        }

        return new Collection(array_filter($done))->sortByDesc('sent_at')->values();
    }

    // A step that Relaticle closed itself names its email. One a person ticked names none, so it is the first email sent while
    // the step was open, also when it is gone by now. The step stored with a link can be a later one, because mail syncs late.
    /**
     * @param  Collection<int, RunMessage>  $links
     * @param  Collection<int, RunEvent>  $events
     */
    private function byHand(Enrollment $enrollment, Collection $links, Collection $events, string $stepId, string $nextId): ?Email
    {
        $opened = $events->where('reason', 'opened')->unique('step_id')->pluck('occurred_at', 'step_id');
        $sent = $events->where('reason', 'sent')->firstWhere('step_id', $stepId);
        if ($sent?->detail !== null) {
            return $links->firstWhere('email_id', $sent->detail)?->email;
        }
        if ($sent === null || ! $opened->has($stepId)) {
            return null;
        }
        // A step that runs without a person never opens, so its turn begins at its planned time.
        $until = $opened->get($nextId)
            ?? $enrollment->run->steps()->withoutGlobalScope(WorkspaceScope::class)->where('step_id', $nextId)->sole()->planned_at;

        return $links->where('source', '!=', RunMessage::SENT)->pluck('email')
            ->filter(static fn (?Email $email): bool => $email?->sent_at?->betweenIncluded($opened->get($stepId), $until) === true)->sortBy('sent_at')->first();
    }

    private function hasSent(Enrollment $enrollment): bool
    {
        return RunEvent::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $enrollment->workspace_id)
            ->where('run_id', $enrollment->run_id)->whereIn('reason', SequenceReportQuery::EVENTS['emails_sent'])->exists();
    }

    private function answerable(User $owner, Email $email): bool
    {
        return $this->isNamed($email) && $this->emails->replyableEmail($owner, $email->workspace_id, $email->id) instanceof Email;
    }

    private function isNamed(Email $email): bool
    {
        return filled($email->thread_id) && ! str_starts_with($email->thread_id, MicrosoftGraphMailService::PENDING_THREAD_ID_PREFIX);
    }
}
