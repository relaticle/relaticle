<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Queries;

use App\Enums\CrmEntity;
use App\Models\Scopes\WorkspaceScope;
use App\Models\User;
use App\Support\EmailAddress;
use App\Support\LikePattern;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Date;
use Relaticle\EmailIntegration\EmailIntegrationServiceProvider;
use Relaticle\EmailIntegration\Enums\EmailDirection;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Models\Scopes\ActiveAccountScope;
use Relaticle\Sequences\Data\AutomationHold;
use Relaticle\Sequences\Data\ReplyDetection;
use Relaticle\Sequences\Data\SendingAllowance;
use Relaticle\Sequences\Execution\Models\Run;
use Relaticle\Sequences\Execution\Models\RunEvent;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Models\RunMessage;
use Relaticle\Sequences\Models\Sequence;
use Relaticle\Sequences\Models\SequenceMessage;
use Relaticle\Sequences\Models\SequenceSignal;
use Relaticle\Sequences\Models\SequenceSuppression;

final readonly class DeliveryQuery
{
    public function __construct(private PlanTermsQuery $terms) {}

    /** @return array{message: SequenceMessage, email: ?Email, state: string, sender: ?string, recipient: ?string, error: ?string}|null the message of the step the run is on */
    public function message(Enrollment $row): ?array
    {
        $run = $row->run;
        $message = match (true) {
            // An earlier attempt says nothing about an email that now waits for its turn.
            ! EmailIntegrationServiceProvider::enabled(), in_array($row->waitReason(), [SendingSlotQuery::WAIT, ConversationQuery::WAIT], true) => null,
            $run->relationLoaded('sequenceMessages') => $run->sequenceMessages->firstWhere('step_id', $run->step_id),
            default => SequenceMessage::query()->withoutGlobalScope(WorkspaceScope::class)
                ->where('workspace_id', $row->workspace_id)->where('run_id', $row->run_id)->where('step_id', $run->step_id)->first(),
        };
        if (! $message instanceof SequenceMessage) {
            return null;
        }
        // A disconnected mailbox keeps its name and the reason its email failed.
        $email = match (true) {
            $message->email_id === null => null,
            $message->relationLoaded('email') => $message->email,
            default => $this->withSender(Email::query()->where('workspace_id', $row->workspace_id))->find($message->email_id),
        };

        // A run held because nobody knows whether the mail left shows that on every surface, in whatever state the message was left.
        $unknown = $row->automationHold() === AutomationHold::UNCERTAIN && $message->canBeSettled();

        return [
            'message' => $message, 'email' => $email, 'state' => $unknown ? SequenceMessage::UNCERTAIN : $message->state,
            'sender' => $email->connectedAccount->email_address ?? $this->sender($row->workspace_id, (string) $row->owner_id, $row->connected_account_id),
            'recipient' => $row->address,
            'error' => $message->state === SequenceMessage::FAILED ? $email?->last_error : null,
        ];
    }

    private function sender(string $workspaceId, string $ownerId, ?string $mailboxId): ?string
    {
        return once(fn (): ?string => $this->terms->mailbox($workspaceId, $ownerId, $mailboxId)?->email_address);
    }

    /** @param  Collection<int, Enrollment>  $rows */
    public function loadEmails(Collection $rows): void
    {
        if (! EmailIntegrationServiceProvider::enabled() || $rows->isEmpty()) {
            return;
        }
        $rows->loadMissing(['run.sequenceMessages.email' => fn (BelongsTo $email): Builder => $this->withSender($email->getQuery())]);
    }

    /**
     * @param  Builder<Email>  $emails
     * @return Builder<Email>
     */
    private function withSender(Builder $emails): Builder
    {
        return $emails->withoutGlobalScope(ActiveAccountScope::class)
            ->with(['connectedAccount' => static fn (BelongsTo $account): BelongsTo => $account->withTrashed()]);
    }

    /**
     * @param  array<array-key, ?string>  $addresses
     * @return array<string, SequenceSuppression>
     */
    public function suppressed(string $workspaceId, array $addresses): array
    {
        $addresses = array_values(array_unique(array_map(EmailAddress::canonicalize(...), array_filter($addresses))));
        if ($addresses === []) {
            return [];
        }

        return SequenceSuppression::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $workspaceId)
            ->live()->whereIn('address', $addresses)->get()->keyBy('address')->all();
    }

    /**
     * @return array{rows: Collection<int, SequenceSuppression>, more: bool, members: array<string, string>, canLift: bool}
     */
    public function suppressions(User $user, string $search = '', int $limit = 50): array
    {
        $workspace = $user->currentWorkspace;
        abort_unless($workspace && $user->can('viewAny', Sequence::class), 403);
        $rows = SequenceSuppression::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $workspace->id)->live()
            ->when(trim($search) !== '', static fn (Builder $query): Builder => $query->where('address', 'ilike', '%'.LikePattern::escape(trim($search)).'%'))
            ->orderByDesc('created_at')->orderByDesc('id')->limit($limit + 1)->get();
        $more = $rows->count() > $limit;
        $rows = $rows->take($limit);

        return [
            'rows' => $rows,
            'more' => $more,
            'members' => User::query()->inWorkspace($workspace->id)->whereKey($rows->pluck('recorded_by')->filter()->unique()->all())->pluck('name', 'id')->all(),
            'canAdd' => $user->can('create', Sequence::class),
            'canLift' => $user->hasWorkspaceCapability($workspace->id, AuthorityQuery::ACTIVATES),
        ];
    }

    /**
     * @param  list<string>  $mailboxIds
     * @return array<string, ReplyDetection>
     */
    public function detections(string $workspaceId, array $mailboxIds): array
    {
        if ($mailboxIds === [] || ! EmailIntegrationServiceProvider::enabled()) {
            return [];
        }

        return ConnectedAccount::query()->where('workspace_id', $workspaceId)->whereKey($mailboxIds)->get()
            ->mapWithKeys(static fn (ConnectedAccount $mailbox): array => [$mailbox->id => ReplyDetection::of($mailbox)])->all();
    }

    /**
     * @param  array<array-key, string>  $mailboxes  mailbox id by the start that would use it
     * @return array<array-key, string> why nothing can leave the mailbox, by the same key
     */
    public function gaps(string $workspaceId, array $mailboxes): array
    {
        if ($mailboxes === [] || ! EmailIntegrationServiceProvider::enabled()) {
            return [];
        }
        $reasons = ConnectedAccount::query()->where('workspace_id', $workspaceId)->whereKey(array_unique($mailboxes))->get()
            ->mapWithKeys(static function (ConnectedAccount $mailbox): array {
                $detection = ReplyDetection::of($mailbox);

                return [$mailbox->id => match (true) {
                    $detection->state === ReplyDetection::GAP => $detection->reason,
                    SendingAllowance::of($mailbox)->isEmpty() => AutomationHold::LIMIT,
                    default => null,
                }];
            });

        return array_filter(array_map(static fn (string $mailboxId): ?string => $reasons->get($mailboxId), $mailboxes));
    }

    /**
     * @param  array<array-key, ?string>  $addresses
     * @return list<string>
     */
    public function awaitingCheck(string $workspaceId, array $addresses): array
    {
        $addresses = array_values(array_unique(array_filter($addresses)));
        if ($addresses === []) {
            return [];
        }

        return array_values(Enrollment::query()->withoutGlobalScope(WorkspaceScope::class)->where('sequence_enrollments.workspace_id', $workspaceId)
            ->whereNull('ended_at')->whereIn('address', $addresses)
            ->whereIn('run_id', Run::query()->withoutGlobalScope(WorkspaceScope::class)->select('id')->where('workspace_id', $workspaceId)
                ->where('state', 'paused')->where('expected_event', 'like', 'match:%'))
            ->distinct()->pluck('address')->all());
    }

    /** @return 'stalled'|'pending'|null */
    public function openSignals(Enrollment $row): ?string
    {
        $threads = null;
        $signals = SequenceSignal::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $row->workspace_id)
            ->whereNull('processed_at')->whereNot('kind', SequenceSignal::ENTRY)->get(['id', 'kind', 'data', 'attempts'])
            ->filter(function (SequenceSignal $signal) use ($row, &$threads): bool {
                // Read raw: a stored kind this code does not list holds every run, because that fails closed.
                return match ($signal->getRawOriginal('kind')) {
                    SequenceSignal::REPLY => ($signal->data['from'] ?? null) === $row->address,
                    SequenceSignal::SENT => ($signal->data['to'] ?? null) === $row->address,
                    SequenceSignal::MEETING => ($signal->data['owner_id'] ?? null) === $row->owner_id && in_array($row->address, $signal->data['attendees'] ?? [], true),
                    SequenceSignal::STAGE => $row->target_type === CrmEntity::Opportunity->value && ($signal->data['opportunity_id'] ?? null) === $row->target_id
                        && ($signal->data['run_id'] ?? null) !== $row->run_id,
                    SequenceSignal::BOUNCE => in_array($row->address, array_column($signal->data['recipients'] ?? [], 'recipient'), true)
                        || in_array(($signal->data['account_id'] ?? '').':'.($signal->data['thread_id'] ?? ''), $threads ??= $this->threads($row), true),
                    default => true,
                };
            });
        if ($signals->isEmpty()) {
            return null;
        }

        return $signals->contains(static fn (SequenceSignal $signal): bool => $signal->attempts >= SequenceSignal::MAX_ATTEMPTS) ? 'stalled' : 'pending';
    }

    /** @return list<string> the conversations of the messages linked to the run, as mailbox id and thread id */
    private function threads(Enrollment $row): array
    {
        return array_values(Email::query()->where('workspace_id', $row->workspace_id)->where('direction', EmailDirection::OUTBOUND)
            ->whereIn('id', RunMessage::query()->withoutGlobalScope(WorkspaceScope::class)->select('email_id')
                ->where('workspace_id', $row->workspace_id)->where('run_id', $row->run_id))
            ->get(['connected_account_id', 'thread_id'])
            ->map(static fn (Email $email): string => "$email->connected_account_id:$email->thread_id")->unique()->all());
    }

    public function lastOutgoingAt(Enrollment $row): ?CarbonInterface
    {
        $logged = RunEvent::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $row->workspace_id)
            ->where('run_id', $row->run_id)->where('reason', 'sent')->max('occurred_at');
        $linked = Email::query()->where('workspace_id', $row->workspace_id)->where('direction', EmailDirection::OUTBOUND)
            ->whereIn('id', RunMessage::query()->withoutGlobalScope(WorkspaceScope::class)->select('email_id')
                ->where('workspace_id', $row->workspace_id)->where('run_id', $row->run_id))->max('sent_at');
        $latest = max((string) $logged, (string) $linked);

        return $latest === '' ? null : Date::parse($latest, 'UTC');
    }
}
