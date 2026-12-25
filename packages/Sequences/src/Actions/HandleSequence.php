<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Actions;

use App\Models\Scopes\WorkspaceScope;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Relaticle\EmailIntegration\Data\AgentConnection;
use Relaticle\Sequences\Data\SequenceOperation;
use Relaticle\Sequences\Data\StepOutcome;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Models\SequenceVersion;
use Relaticle\Sequences\Queries\RunRefusalQuery;
use Relaticle\Sequences\Queries\SequencesQuery;

final readonly class HandleSequence
{
    public function __construct(
        private SequencesQuery $query,
        private RunRefusalQuery $refusals,
        private SaveSequence $save,
        private PublishSequence $publish,
        private SetSequenceEnabled $enable,
        private LockSequence $lock,
        private EnrollRecord $enroll,
        private ResolveStep $resolve,
        private StopRun $stop,
        private PauseRun $pause,
        private ResumeRun $resume,
        private ReassignStep $reassign,
        private OptOutRun $optOut,
        private RecordContact $contact,
        private DuplicateSequence $duplicate,
        private ArchiveSequence $archive,
        private RestoreSequence $restore,
        private DeleteSequence $delete,
    ) {}

    /**
     * @return array{data: list<array<string, mixed>>}
     */
    public function execute(User $user, string $operation, mixed $data, ?AgentConnection $connection = null): array
    {
        $this->query->authorize($user);
        $request = new SequenceOperation($operation);
        throw_unless($request->isWrite(), InvalidArgumentException::class, "[{$operation}] is not a write.");
        $records = $request->input($data)['records'];

        return ['data' => $request->each(is_array($records) ? $records : [], function (array $row) use ($user, $operation, $connection): array {
            if ($operation !== SequenceOperation::COMMAND || $row['command'] !== Enrollment::STOPPED) {
                $this->query->requirePlan($user);
            }

            return match ($operation) {
                SequenceOperation::SAVE => $this->saved($user, $row),
                SequenceOperation::PUBLISH => $this->published($user, $row),
                SequenceOperation::ENROLL => $this->enrolled($user, $row, $connection),
                SequenceOperation::COMMAND => $this->changed($user, $row, $connection),
                SequenceOperation::MANAGE => $this->managed($user, $row),
                default => throw new InvalidArgumentException("[{$operation}] has no action."),
            };
        })];
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function saved(User $user, array $row): array
    {
        $sequence = isset($row['sequence_id']) ? $this->query->find($user, (string) $row['sequence_id']) : null;
        $draft = SequenceOperation::draft($user, $sequence, $row);
        $saved = $this->save->execute($user, $sequence, ['name' => $row['name'], ...Arr::only($row, ['description']), ...$draft->toArray()], $this->revision($row));

        return $this->query->sequence($this->query->find($user, $saved->id), detail: true);
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function published(User $user, array $row): array
    {
        return DB::transaction(function () use ($user, $row): array {
            $sequence = $this->query->find($user, (string) $row['sequence_id']);
            $revision = $this->revision($row);

            if (($row['publish'] ?? true) !== false) {
                $this->publish->execute($user, $sequence, $revision);
                $sequence = $this->query->find($user, $sequence->id);
                $revision = $sequence->revision;
            } else {
                $this->lock->execute($user, $sequence, $revision);
            }

            if (is_bool($row['accept_starts'] ?? null) && $sequence->enabled !== $row['accept_starts']) {
                $this->enable->execute($user, $sequence, $revision, $row['accept_starts']);
                $sequence = $this->query->find($user, $sequence->id);
            }

            return $this->query->sequence($sequence);
        });
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function enrolled(User $user, array $row, ?AgentConnection $connection): array
    {
        $version = SequenceVersion::query()->withoutGlobalScope(WorkspaceScope::class)
            ->where('workspace_id', $user->currentWorkspace->getKey())
            ->where('sequence_id', $this->query->find($user, (string) $row['sequence_id'])->id)
            ->findOrFail((string) $row['version_id']);
        $result = $this->enroll->execute($user, $version, SequenceOperation::enrollment($row), (string) $row['request_id'], $connection);
        $outcome = ['disposition' => $result->disposition, 'reason' => $result->reason, 'sequence_id' => $version->sequence_id];

        if ($result->enrollmentId === null) {
            return $outcome;
        }

        return [...$this->query->run($user, Enrollment::query()->visibleTo($user)->findOrFail($result->enrollmentId)), ...$outcome];
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function changed(User $user, array $row, ?AgentConnection $connection): array
    {
        $run = Enrollment::query()->visibleTo($user)->findOrFail((string) $row['enrollment_id']);
        $step = (string) $row['step_id'];
        $id = (string) $row['request_id'];
        $revision = $this->revision($row);
        $at = SequenceOperation::at($row);
        $command = (string) $row['command'];

        try {
            match ($command) {
                'stopped' => $this->stop->execute($user, $run, (string) $row['reason'], $id),
                'paused' => $this->pause->execute($user, $run, $step, (string) $row['reason'], $id, $revision),
                'resumed' => $this->resume->execute($user, $run, $step, $at ?? now(), $id, $revision, $connection),
                'reassigned' => $this->reassign->execute($user, $run, $step, (string) $row['assignee_id'], $id, $revision),
                'opted_out' => $this->optOut->execute($user, $run, $step, $id, $revision),
                RecordContact::EVENT => $this->contact->execute($user, $run, $at ?? now(), $id, $revision),
                default => $this->resolve->execute($user, $run, $step, new StepOutcome($command, $at, $revision), $id),
            };
        } catch (ValidationException $exception) {
            throw $this->explained($user, $row, $exception);
        }

        return $this->query->run($user, Enrollment::query()->visibleTo($user)->findOrFail($run->id));
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function managed(User $user, array $row): array
    {
        $sequence = $this->query->find($user, (string) $row['sequence_id']);
        $revision = $this->revision($row);
        if ($row['command'] === 'deleted') {
            $this->delete->execute($user, $sequence, $revision);

            return ['id' => $sequence->id, 'name' => $sequence->name, 'status' => 'deleted'];
        }
        $changed = match ($row['command']) {
            'duplicated' => $this->duplicate->execute($user, $sequence, (string) $row['request_id'], $revision),
            'archived' => $this->archive->execute($user, $sequence, ($row['stop_runs'] ?? false) === true, $revision),
            default => $this->restore->execute($user, $sequence, $revision),
        };

        return $this->query->sequence($this->query->find($user, $changed->id));
    }

    /** @param  array<string, mixed>  $row */
    private function explained(User $user, array $row, ValidationException $exception): ValidationException
    {
        $key = (string) array_key_first($exception->errors());
        $reason = match ($key) {
            'request' => 'This request_id was already used for a different update of this run. Send a new one.',
            'stale', 'outcome', 'date' => $this->refusals->find($user, $this->query->run($user, Enrollment::query()->visibleTo($user)->findOrFail((string) $row['enrollment_id'])), $row),
            default => null,
        };

        return $reason === null ? $exception : ValidationException::withMessages([$key => $reason]);
    }

    /** @param  array<string, mixed>  $row */
    private function revision(array $row): int
    {
        return is_numeric($row['revision']) ? (int) $row['revision'] : 0;
    }
}
