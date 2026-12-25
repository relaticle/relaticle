<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Actions;

use App\Contracts\Entitlements;
use App\Enums\CreationSource;
use App\Enums\CrmEntity;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Database\AdvisoryLock;
use Illuminate\Validation\ValidationException;
use Relaticle\Sequences\Data\EnrollmentInput;
use Relaticle\Sequences\Data\EnrollmentPreview;
use Relaticle\Sequences\Data\Trigger;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Models\Proposal;
use Relaticle\Sequences\Models\Sequence;
use Relaticle\Sequences\Models\SequenceSignal;
use Relaticle\Sequences\Models\SequenceVersion;
use Relaticle\Sequences\Models\TriggerSwitch;
use Relaticle\Sequences\Notifications\DecisionNeededNotification;
use Relaticle\Sequences\Queries\EnrollmentPreviewQuery;
use Relaticle\Sequences\Queries\EntryQuery;
use Symfony\Component\HttpKernel\Exception\HttpException;

final readonly class EvaluateTrigger
{
    public function __construct(
        private AdvisoryLock $lock, private EnrollmentPreviewQuery $previews, private EnrollRecord $enroll, private EntryQuery $entry, private WithdrawAutomaticStart $withdraw,
        private Entitlements $entitlements,
    ) {}

    public function execute(SequenceSignal $signal, SequenceVersion $version): void
    {
        $record = (string) ($signal->data['record_id'] ?? '');
        $entity = (string) ($signal->data['entity'] ?? '');
        $outcome = $this->lock->transactional("entry:$version->sequence_id:$entity:$record", fn (): string => $this->evaluate($signal, $version, $entity, $record));
        $signal->update(['outcomes' => [...($signal->outcomes ?? []), $version->id => $outcome]]);
    }

    private function evaluate(SequenceSignal $signal, SequenceVersion $version, string $entity, string $record): string
    {
        $trigger = $version->definition->trigger;
        $switch = TriggerSwitch::query()->where('version_id', $version->id)->live()->first();
        $handled = Proposal::query()->where('version_id', $version->id)->where('signal_id', $signal->id)->value('state');
        $reason = match (true) {
            $handled !== null => "handled:$handled",
            ! $switch instanceof TriggerSwitch, ! $trigger instanceof Trigger => 'off',
            $signal->occurred_at->lessThan($switch->live_since) => 'early',
            ! $trigger->allows(CreationSource::tryFrom($signal->source) ?? CreationSource::SYSTEM) => 'source',
            ! $trigger->matches($signal->data) => 'event',
            ! CrmEntity::from($entity)->model()::query()->whereKey($record)->exists() => 'deleted',
            Enrollment::query()->where('sequence_id', $version->sequence_id)->where('target_type', $entity)->where('target_id', $record)->whereNull('ended_at')->exists() => 'enrolled',
            Proposal::query()->where('sequence_id', $version->sequence_id)->where('target_type', $entity)->where('target_id', $record)->where('state', Proposal::OPEN)->exists() => 'proposed',
            default => null,
        };
        if ($reason !== null) {
            return str_starts_with($reason, 'handled:') ? substr($reason, 8) : "dropped:$reason";
        }

        $workspace = Workspace::query()->findOrFail($version->workspace_id);
        if (! $this->entitlements->allowsSequences($workspace)) {
            return 'dropped:subscription';
        }
        [$starter, $viewer] = $this->entry->actors($workspace, $switch);
        if ($switch->mode() === Trigger::AUTOMATIC && ! $starter instanceof User) {
            $this->withdraw->execute($workspace->id, (string) $switch->automatic_by, $version->id);
        }
        if (! $viewer instanceof User) {
            return 'dropped:owner';
        }
        try {
            if (! $trigger->passes($viewer, $record)) {
                return 'dropped:filter';
            }
        } catch (ValidationException) {
            return $this->propose($viewer, $signal, $version, $entity, $record, 'filter');
        }

        [$input, $preview] = $this->previewed($viewer, $version, $entity, $record);
        $unclear = $this->unclear($version, $preview);
        if ($unclear === null && $starter instanceof User) {
            return $this->start($signal, $version, $starter, $input, $preview, $entity, $record);
        }

        return $preview->existingId || $preview->duplicate
            ? 'dropped:enrolled'
            : $this->propose($viewer, $signal, $version, $entity, $record, $unclear, $preview);
    }

    /** @return array{EnrollmentInput, EnrollmentPreview} */
    private function previewed(User $viewer, SequenceVersion $version, string $entity, string $record): array
    {
        $at = now()->getTimestamp();
        $input = static fn (?string $recipient = null): EnrollmentInput => new EnrollmentInput(
            CrmEntity::from($entity), $record, "$entity:$record", $recipient, ownerId: $viewer->id, previewAt: $at);
        $preview = $this->previews->preview($viewer, $version, $chosen = $input());
        if (! $preview->recipient && count($preview->people) === 1) {
            $preview = $this->previews->preview($viewer, $version, $chosen = $input(array_key_first($preview->people)));
        }

        return [$chosen, $preview];
    }

    private function unclear(SequenceVersion $version, EnrollmentPreview $preview): ?string
    {
        return match (true) {
            $preview->lacksAddress($version->definition->sendsMail()) => 'recipient',
            $preview->restartId !== null => 'restart',
            $version->definition->needsRecipient() && ! $preview->recipient => 'recipient',
            $preview->reasons !== [], ! $preview->target, ! $preview->owner, $preview->dates === [] => 'preview',
            $preview->overlap => 'overlap',
            default => null,
        };
    }

    private function start(SequenceSignal $signal, SequenceVersion $version, User $starter, EnrollmentInput $input, EnrollmentPreview $preview, string $entity, string $record): string
    {
        $approved = new EnrollmentInput($input->sourceType, $record, $input->target, $input->recipientId, $input->address, $starter->id,
            previewAt: $input->previewAt, approval: $preview->approval($version->id));
        try {
            $result = $this->enroll->execute($starter, $version, $approved, "trigger:$signal->id:$version->id");
        } catch (HttpException|ValidationException) {
            return $this->propose($starter, $signal, $version, $entity, $record, 'changed', $preview);
        }
        if ($result->enrollmentId === null || ! in_array($result->disposition, ['started', 'pending'], true)) {
            return $this->propose($starter, $signal, $version, $entity, $record, 'changed', $preview);
        }
        $this->record($signal, $version, $entity, $record, Proposal::STARTED, null, $preview, ['enrollment_id' => $result->enrollmentId, 'resolved_by' => $starter->id, 'resolved_at' => now()]);

        return Proposal::STARTED;
    }

    private function propose(User $viewer, SequenceSignal $signal, SequenceVersion $version, string $entity, string $record, ?string $unclear, ?EnrollmentPreview $preview = null): string
    {
        $this->record($signal, $version, $entity, $record, Proposal::OPEN, $unclear, $preview);
        $viewer->notify(new DecisionNeededNotification(Sequence::query()->findOrFail($version->sequence_id), $viewer->id, DecisionNeededNotification::PROPOSALS));

        return $unclear === null ? 'proposed' : "proposed:$unclear";
    }

    /** @param  array<string, mixed>  $more */
    private function record(SequenceSignal $signal, SequenceVersion $version, string $entity, string $record, string $state, ?string $unclear, ?EnrollmentPreview $preview, array $more = []): void
    {
        Proposal::query()->create([
            'workspace_id' => $version->workspace_id, 'sequence_id' => $version->sequence_id, 'version_id' => $version->id, 'signal_id' => $signal->id,
            'target_type' => $entity, 'target_id' => $record, 'recipient_id' => $preview?->recipient?->id, 'state' => $state, 'unclear' => $unclear,
            'detail' => [
                'event' => $signal->data['event'], 'field' => $signal->data['field'] ?? null, 'from' => $signal->data['from'] ?? null, 'to' => $signal->data['to'] ?? null,
                'source' => $signal->source, 'actor_id' => $signal->actor_id, 'reasons' => $unclear === 'preview' ? $preview->reasons ?? [] : [],
            ],
            'matched_at' => $signal->occurred_at, ...$more,
        ]);
    }
}
