<?php

declare(strict_types=1);

namespace Relaticle\Chat\Services\Tools;

use App\Models\Task;
use App\Models\User;
use App\Support\CustomAttributeOptionPlan;
use App\Support\PlainText;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Relaticle\Chat\Enums\ProposalEntity;
use Relaticle\Chat\Models\PendingAction;
use Relaticle\Chat\Support\PlanReference;
use Relaticle\Chat\Support\ProposalPayload;
use Relaticle\Chat\Support\RecordNameResolver;
use Relaticle\Sequences\Data\SequenceOperation;
use Relaticle\Sequences\Data\Step;
use Relaticle\Sequences\Data\Trigger;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Models\Sequence;
use Relaticle\Sequences\Queries\RecordChangesQuery;
use Relaticle\Sequences\Queries\SequencesQuery;
use Relaticle\Sequences\Queries\StageOptionsQuery;
use Symfony\Component\HttpKernel\Exception\HttpException;

final readonly class SequenceDisplay
{
    private const string TYPE = 'sequence';

    public function __construct(
        private SequencesQuery $query,
        private RecordNameResolver $names,
        private StageOptionsQuery $stages,
        private RecordChangesQuery $changes,
    ) {}

    /**
     * @param  array<string, mixed>  $row
     * @return array{entity: ProposalEntity, display: array<string, mixed>, record: array<string, mixed>}|string
     */
    public function proposal(User $user, string $operation, array $row): array|string
    {
        try {
            return match ($operation) {
                SequenceOperation::SAVE => $this->save($user, $row),
                SequenceOperation::PUBLISH => $this->publish($user, $row),
                SequenceOperation::ENROLL => $this->enroll($user, $row),
                default => $this->update($user, $row),
            };
        } catch (ValidationException $exception) {
            return implode(' ', Arr::flatten($exception->errors()));
        } catch (ModelNotFoundException) {
            return __('sequences::enroll.unavailable');
        } catch (HttpException $exception) {
            return $exception->getStatusCode() === 403 ? __('sequences::work.denied') : __('sequences::enroll.unavailable');
        }
    }

    /**
     * @param  array{data: list<array<string, mixed>>, total?: int, from?: int}  $result
     * @return array<string, mixed>
     */
    public function block(User $user, string $operation, array $result): array
    {
        $rows = array_values(array_filter($result['data'], static fn (array $row): bool => ! isset($row['error'])));

        if ($operation === SequenceOperation::GET) {
            return $this->sequenceCard($user, $rows[0] ?? []);
        }

        if ($operation === SequenceOperation::REPORT) {
            return $this->reportCard($rows[0] ?? []);
        }

        [$title, $core, $columns, $cells] = match ($operation) {
            SequenceOperation::LIST => [
                __('sequences::sequences.title'),
                'name',
                ['name' => __('sequences::sequences.name'), 'status' => __('sequences::sequences.status'), 'enrollment' => __('sequences::editor.enrollment')],
                fn (array $row): array => ['name' => $this->text($row['name'] ?? null), ...$this->statusCells($row)],
            ],
            SequenceOperation::PREVIEW => [
                __('sequences::editor.preview'),
                'name',
                ['name' => __('Record'), 'sequence' => __('sequences::enroll.sequence'), 'disposition' => __('sequences::sequences.status'), 'first' => __('sequences::enroll.first')],
                fn (array $row): array => [
                    'name' => $this->text($row['name'] ?? null),
                    'sequence' => $this->text($row['sequence'] ?? null),
                    'disposition' => $this->translated('sequences::enroll.', $row['disposition'] ?? null),
                    'first' => $this->date($user, Arr::first(Arr::wrap($row['dates'] ?? []))),
                ],
            ],
            default => [
                Str::ucfirst(ProposalEntity::SequenceEnrollment->plural(2)),
                'target',
                ['target' => __('Record'), 'sequence' => __('sequences::enroll.sequence'), 'state' => __('sequences::sequences.status'), 'step' => __('sequences::progress.current'), 'planned' => __('sequences::progress.planned')],
                fn (array $row): array => [
                    'target' => $this->text($row['target'] ?? null),
                    'sequence' => $this->text($row['name'] ?? null),
                    'state' => is_string($row['state'] ?? null) ? Enrollment::stateLabel($row['state']) : '',
                    'step' => $this->text(is_array($row['step'] ?? null) ? ($row['step']['title'] ?? null) : null),
                    'planned' => $this->date($user, $row['planned_at'] ?? null),
                ],
            ],
        };

        return [
            'block' => 'records_table',
            'title' => $title,
            'type' => self::TYPE,
            'core' => $core,
            'columns' => array_map(static fn (string $key, string $label): array => ['key' => $key, 'label' => $label], array_keys($columns), $columns),
            'rows' => array_map(fn (array $row, int $index): array => [
                'id' => $this->text($row['id'] ?? null) ?: "row-{$index}",
                ...(is_string($row['url'] ?? null) ? ['url' => $row['url']] : []),
                'cells' => $cells($row),
            ], $rows, array_keys($rows)),
            'total' => $result['total'] ?? count($rows),
            'from' => $result['from'] ?? ($rows === [] ? 0 : 1),
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function sequenceCard(User $user, array $row): array
    {
        $draft = is_array($row['draft'] ?? null) ? $row['draft'] : [];

        return [
            'block' => 'record_card',
            'title' => $this->text($row['name'] ?? null),
            'type' => self::TYPE,
            'url' => is_string($row['url'] ?? null) ? $row['url'] : null,
            'fields' => [
                ...array_map(
                    static fn (string $label, string $value): array => ['label' => $label, 'value' => $value, 'type' => 'text'],
                    [__('sequences::sequences.status'), __('sequences::editor.enrollment')],
                    array_values($this->statusCells($row)),
                ),
                [...$this->stepsRow($user, $draft), 'type' => 'badges'],
                ['label' => __('sequences::editor.schedule'), 'value' => $this->schedule($draft), 'type' => 'text'],
                ['label' => __('sequences::trigger.heading'), 'value' => $this->entryState($user, $row) ?? $this->entry($user, $draft), 'type' => 'text'],
                ['label' => __('sequences::editor.exits'), 'value' => $this->exits($user, $draft), 'type' => 'text'],
                ...(is_string($row['automation_note'] ?? null) ? [['label' => __('sequences::authority.heading'), 'value' => str_replace('review_url', $this->text($row['review_url'] ?? null), $row['automation_note']), 'type' => 'text']] : []),
            ],
        ];
    }

    /**
     * Each kind of total keeps its own line, so no reader takes finished runs or recorded events for one sum.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function reportCard(array $row): array
    {
        $line = static function (mixed $totals, string $count): string {
            $shown = array_filter(is_array($totals) ? $totals : [], static fn (mixed $total): bool => is_array($total) && ($total[$count] ?? 0) > 0);
            $texts = array_map(static fn (array $total): string => $total['label'].' '.(($total['events'] ?? $total['runs']) === $total['runs']
                ? $total['runs']
                : trans_choice('sequences::report.in_runs', $total['runs'], ['events' => $total['events']])), $shown);

            return $texts === [] ? (string) __('None') : implode(' · ', $texts);
        };
        $runs = is_int($row['runs'] ?? null) ? $row['runs'] : 0;
        $opened = is_int($row['opened'] ?? null) ? $row['opened'] : $runs;
        $proposals = is_int($row['proposals'] ?? null) ? $row['proposals'] : 0;

        return [
            'block' => 'record_card',
            'title' => $this->text($row['name'] ?? null),
            'type' => self::TYPE,
            'url' => is_string($row['url'] ?? null) ? $row['url'] : null,
            'fields' => [
                ['label' => __('sequences::report.heading'), 'value' => trans_choice('sequences::report.'.($opened === $runs ? 'total' : 'opened'), $runs, ['count' => $runs, 'opened' => $opened]), 'type' => 'text'],
                ['label' => __('sequences::sequences.status'), 'value' => $line($row['statuses'] ?? [], 'runs'), 'type' => 'text'],
                ['label' => __('sequences::report.recorded'), 'value' => $line($row['events'] ?? [], 'events'), 'type' => 'text'],
                ['label' => __('sequences::report.ended'), 'value' => $line($row['exits'] ?? [], 'runs'), 'type' => 'text'],
                ...($proposals > 0 ? [['label' => __('sequences::report.proposals'), 'value' => (string) $proposals, 'type' => 'text']] : []),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array{status: string, enrollment: string}
     */
    private function statusCells(array $row): array
    {
        $published = is_int($row['version'] ?? null)
            ? __('sequences::editor.published', ['number' => $row['version']])
            : __('sequences::sequences.draft');

        return [
            'status' => ($row['unpublished_changes'] ?? false) === true && is_int($row['version'] ?? null)
                ? $published.' · '.__('sequences::editor.unpublished')
                : $published,
            'enrollment' => ($row['accept_starts'] ?? false) === true ? __('sequences::editor.enabled') : __('sequences::editor.disabled'),
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array{entity: ProposalEntity, display: array<string, mixed>, record: array<string, mixed>}|string
     */
    private function save(User $user, array $row): array|string
    {
        $sequence = isset($row['sequence_id']) ? $this->query->find($user, $this->text($row['sequence_id'])) : null;

        if ($sequence instanceof Sequence ? $user->cannot('update', $sequence) : $user->cannot('create', Sequence::class)) {
            return __('sequences::work.denied');
        }

        if (! $sequence instanceof Sequence && $this->revision($row) !== 0) {
            return 'A new sequence is saved with revision 0. To edit an existing one, pass its sequence_id and current revision.';
        }

        if ($sequence instanceof Sequence && $sequence->revision !== $this->revision($row)) {
            return $this->staleSequence($sequence);
        }

        $draft = SequenceOperation::draft($user, $sequence, $row)->toArray();
        $name = trim($this->text($row['name']));

        return $this->card(ProposalEntity::Sequence, $name, [
            ['label' => __('sequences::sequences.name'), 'value' => $name],
            $this->stepsRow($user, $draft),
            ...$this->noteRows($user, $draft),
            ['label' => __('sequences::editor.schedule'), 'value' => $this->schedule($draft)],
            ['label' => __('sequences::trigger.heading'), 'value' => $this->entry($user, $draft)],
            ['label' => __('sequences::editor.exits'), 'value' => $this->exits($user, $draft)],
            ...$this->authorityRows($draft),
        ], $row);
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array{entity: ProposalEntity, display: array<string, mixed>, record: array<string, mixed>}|string
     */
    private function publish(User $user, array $row): array|string
    {
        $id = $this->text($row['sequence_id']);
        $target = PlanReference::target($id);
        $accepts = is_bool($row['accept_starts'] ?? null) ? $row['accept_starts'] : null;
        $enrollment = $accepts === null ? [] : [['label' => __('sequences::editor.enrollment'), 'value' => $accepts ? __('sequences::editor.enabled') : __('sequences::editor.disabled')]];

        if (($row['publish'] ?? true) === false) {
            return $target === null
                ? $this->toggle($user, $row, $accepts === true, $enrollment)
                : 'A sequence saved in this turn has no published version yet. Publish it in this call, or leave it as a draft.';
        }

        if ($target !== null) {
            $name = $this->names->name($id, Sequence::class, $user->currentWorkspace);
            $expected = $this->revisionAfter($user, $target);

            return $expected !== null && $expected !== $this->revision($row)
                ? "The save step this refers to leaves the sequence at revision {$expected}. Pass revision {$expected}."
                : $this->card(ProposalEntity::SequencePublication, $name, [['label' => __('sequences::enroll.sequence'), 'value' => $name], ...$enrollment], $row);
        }

        $sequence = $this->query->find($user, $id);

        $deleted = array_diff($sequence->draft->exitStages, array_keys($this->stages->names($user->currentWorkspace)));

        return $this->blocked($user, $sequence, $row)
            ?? ($sequence->draft->steps === [] ? (string) __('sequences::editor.empty') : null)
            ?? ($deleted === [] ? null : (string) __('sequences::editor.invalid_stage', ['input' => implode(', ', $deleted)]))
            ?? $this->card(ProposalEntity::SequencePublication, $sequence->name, [
                ['label' => __('sequences::enroll.sequence'), 'value' => $sequence->name],
                $this->stepsRow($user, $sequence->draft->toArray()),
                ...$this->noteRows($user, $sequence->draft->toArray()),
                ['label' => __('sequences::trigger.heading'), 'value' => $this->entry($user, $sequence->draft->toArray())],
                ['label' => __('sequences::editor.exits'), 'value' => $this->exits($user, $sequence->draft->toArray())],
                ...$this->authorityRows($sequence->draft->toArray()),
                ...$enrollment,
            ], $row);
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  list<array<string, mixed>>  $enrollment
     * @return array{entity: ProposalEntity, display: array<string, mixed>, record: array<string, mixed>}|string
     */
    private function toggle(User $user, array $row, bool $accepts, array $enrollment): array|string
    {
        $sequence = $this->query->find($user, $this->text($row['sequence_id']));

        if ($sequence->enabled === $accepts) {
            return $accepts ? 'This sequence already accepts new enrollments.' : 'New enrollments are already off for this sequence.';
        }

        if ($accepts && $sequence->published_version_id === null) {
            return __('sequences::editor.publish_first');
        }

        return $this->blocked($user, $sequence, $row)
            ?? $this->card($accepts ? ProposalEntity::SequenceEnabling : ProposalEntity::SequenceDisabling, $sequence->name, [
                ['label' => __('sequences::enroll.sequence'), 'value' => $sequence->name],
                ...$enrollment,
                ['label' => __('sequences::sequences.status'), 'value' => $this->statusCells($this->query->sequence($sequence))['status']],
            ], $row);
    }

    /** @param  array<string, mixed>  $row */
    private function blocked(User $user, Sequence $sequence, array $row): ?string
    {
        return match (true) {
            $user->cannot('update', $sequence) => (string) __('sequences::work.denied'),
            $sequence->revision !== $this->revision($row) => $this->staleSequence($sequence),
            default => null,
        };
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array{entity: ProposalEntity, display: array<string, mixed>, record: array<string, mixed>}|string
     */
    private function enroll(User $user, array $row): array|string
    {
        $preview = $this->query->preview($user, Arr::except($row, ['version_id']));
        $record = is_array($preview['record']) ? $preview['record'] : [];
        $reasons = array_filter(is_array($preview['reasons']) ? $preview['reasons'] : [], is_string(...));
        $notices = array_values(array_filter(is_array($preview['notices'] ?? null) ? $preview['notices'] : [], is_string(...)));
        $isCurrent = ($record['version_id'] ?? null) === $row['version_id'];

        if (is_string($preview['existing_id'])) {
            return __('sequences::progress.existing');
        }

        if (! $isCurrent || $reasons !== [] || $preview['disposition'] === 'skip') {
            return trim(implode(' ', [
                $isCurrent ? __('sequences::progress.changed') : __('sequences::enroll.stale'),
                ...$reasons,
                'Call PreviewEnrollmentTool again and pass the `record` it returns.',
            ]));
        }

        $name = $this->text($preview['name']);

        return $this->card(ProposalEntity::SequenceEnrollment, $name, [
            ['label' => __('Record'), 'value' => $name],
            ['label' => __('sequences::enroll.sequence'), 'value' => $this->text($preview['sequence'])],
            ...$this->audienceRows($preview, $record),
            ...array_map(static fn (string $notice): array => ['label' => __('sequences::enroll.notice'), 'value' => $notice], $notices),
            ['label' => __('sequences::enroll.first'), 'value' => $this->date($user, Arr::first(Arr::wrap($preview['dates'])))],
            ...$this->overrideRows($user, $preview),
            ...$this->messageRows($preview),
        ], $record);
    }

    /**
     * @param  array<string, mixed>  $preview
     * @param  array<array-key, mixed>  $record
     * @return list<array<string, mixed>>
     */
    private function audienceRows(array $preview, array $record): array
    {
        $target = $this->text($record['target'] ?? null);
        $recipient = $this->text($record['recipient_id'] ?? null);
        $source = $this->text($record['source_id'] ?? null);

        return array_values(array_filter([
            $target === $this->text($record['source_type'] ?? null).':'.$source ? null
                : ['label' => __('sequences::enroll.followed'), 'value' => $this->text(Arr::get($preview, "targets.{$target}"))],
            in_array($recipient, ['', $source], true) ? null
                : ['label' => __('sequences::enroll.recipient'), 'value' => $this->text(Arr::get($preview, "people.{$recipient}"))],
            is_string($record['address'] ?? null) ? ['label' => __('sequences::enroll.to_address'), 'value' => $record['address']] : null,
            ['label' => __('sequences::editor.owner'), 'value' => $this->text($preview['owner'])],
            is_string($record['restart_after'] ?? null) ? ['label' => __('sequences::progress.restart'), 'value' => __('sequences::enroll.restarts')] : null,
            $preview['overlap'] === true ? ['label' => __('sequences::progress.pending'), 'value' => __('sequences::progress.overlap')] : null,
        ]));
    }

    /**
     * @param  array<string, mixed>  $preview
     * @return list<array<string, mixed>>
     */
    private function overrideRows(User $user, array $preview): array
    {
        $published = $this->query->find($user, $this->text($preview['sequence_id']))->publishedVersion?->definition->toArray()['steps'] ?? [];
        $rows = [];

        foreach (array_values(Arr::wrap($preview['steps'])) as $index => $step) {
            $original = $published[$index] ?? null;

            if (! is_array($step) || ! is_array($original)) {
                continue;
            }

            $label = __('sequences::editor.step', ['number' => $index + 1]);
            $changes = [
                [$this->text($original['title'] ?? null), $this->text($step['title'] ?? null)],
                [$this->wait($original), $this->wait($step)],
                [$this->text($original['notes'] ?? null), $this->text($step['notes'] ?? null)],
            ];

            foreach ($changes as [$old, $new]) {
                if ($old !== $new) {
                    $rows[] = ['label' => $label, 'old' => $old, 'new' => $new];
                }
            }
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array{entity: ProposalEntity, display: array<string, mixed>, record: array<string, mixed>}|string
     */
    private function update(User $user, array $row): array|string
    {
        $run = $this->query->read($user, SequenceOperation::RUNS, ['enrollment_id' => $row['enrollment_id']])['data'][0] ?? null;

        if ($run === null) {
            return __('sequences::enroll.unavailable');
        }

        if ($run['step_id'] !== $row['step_id'] || $run['revision'] !== $this->revision($row)) {
            return __('sequences::work.stale').' Call ListSequenceRunsTool with this enrollment_id and copy step_id and revision from it.';
        }

        $command = $this->text($row['command']);
        $assignee = is_string($row['assignee_id'] ?? null)
            ? User::query()->memberOf($user->currentWorkspace)->whereKey($row['assignee_id'])->value('name')
            : null;
        $refusal = $this->refusal($user, $run, $command, $command !== 'reassigned' || is_string($assignee));

        if ($refusal !== null) {
            return $refusal;
        }

        $name = $this->text($run['target'] ?? null);
        $check = $command === 'resumed' && is_array($run['match'] ?? null) ? $this->text($run['match']['kind'] ?? null) : null;

        return $this->card(ProposalEntity::SequenceRunUpdate, $name, array_values(array_filter([
            ['label' => __('Record'), 'value' => $name],
            ['label' => __('sequences::enroll.sequence'), 'value' => $this->text($run['name'] ?? null)],
            ['label' => __('sequences::progress.current'), 'value' => $this->text(is_array($run['step'] ?? null) ? ($run['step']['title'] ?? null) : null)],
            ['label' => __('sequences::sequences.status'), 'value' => __("sequences::work.{$command}")],
            $command === 'opted_out' ? ['label' => __('sequences::enroll.address'), 'value' => $this->text($run['address'] ?? null)] : null,
            $check === null ? null : ['label' => __("sequences::progress.match_$check"), 'value' => __('sequences::progress.match_dismissed')],
            is_string($row['at'] ?? null) && $check === null ? ['label' => __('When'), 'value' => $this->date($user, $row['at'])] : null,
            is_string($row['reason'] ?? null) ? ['label' => __('sequences::work.reason'), 'value' => $row['reason']] : null,
            is_string($assignee) ? ['label' => __('sequences::editor.assignee'), 'value' => $assignee] : null,
        ])), $row);
    }

    /** @param  array<string, mixed>  $run */
    private function refusal(User $user, array $run, string $command, bool $hasAssignee): ?string
    {
        $state = match ($run['state']) {
            'outcome_needed' => 'open',
            'match_needed' => 'paused',
            'approval_needed', 'queued' => 'waiting',
            default => $this->text($run['state']),
        };
        $outcomes = array_filter(is_array($run['outcomes']) ? $run['outcomes'] : [], is_string(...));
        $allowed = match ($command) {
            'paused' => ['waiting', 'open'],
            'resumed' => ['paused'],
            'reassigned' => ['waiting', 'open', 'paused'],
            default => null,
        };

        return match (true) {
            $user->cannot('create', Task::class), $user->cannot('update', $this->query->find($user, $this->text($run['sequence_id']))) => (string) __('sequences::work.denied'),
            $run['ended'] === true => 'This enrollment has ended, so it takes no update.',
            $command === 'opted_out' => blank($run['address'] ?? null) ? (string) __('sequences::work.no_address') : null,
            $run['state'] === 'match_needed' && ! in_array($command, ['resumed', 'stopped', 'reassigned'], true) => $this->checkNeeded($run),
            $command === 'reassigned' && is_array($run['step']) && ($run['step']['mode'] ?? 'reminder') !== 'reminder' => (string) __('sequences::authority.reassign'),
            $run['state'] === 'automation_held' && $command !== 'stopped' && ! in_array($command, $outcomes, true) => 'The current step runs without a person and is held: '.$this->text($run['automation_hold']['detail'] ?? null).' '.$this->wayOut($run, in_array('skipped', $outcomes, true)),
            $run['state'] === 'review_needed' && $command !== 'stopped' => 'The current step is held for review, because a value approved at enrollment changed or is missing. The enrollment owner reviews it in the app, on the Recipients tab of the sequence. Until then the run can only be stopped.',
            $allowed === null && $command !== 'stopped' && in_array($run['state'], ['approval_needed', 'queued'], true) => $this->messagePending($run['state'] === 'queued'),
            $allowed !== null && ! in_array($state, $allowed, true) => "A run can be {$command} only while it is ".implode(' or ', $allowed).". This run is {$state}.",
            ! $hasAssignee => __('sequences::work.member').' Call ListWorkspaceMembersTool for the member ids.',
            $allowed !== null || $command === 'stopped' || in_array($command, $outcomes, true) => null,
            $outcomes === [] => 'The current step is not open for an outcome yet. It opens when its task is created at the planned time.',
            default => 'The current step accepts: '.implode(', ', $outcomes).'.',
        };
    }

    private function messagePending(bool $queued): string
    {
        return $queued
            ? 'The email of the current step is queued and leaves at its sending time. The run moves on once the email is recorded as sent, so no outcome is logged for it. Its owner sees it in the app, on the Recipients tab of the sequence. Pausing or stopping the run cancels the email while it has not been handed to the mail provider.'
            : 'The current step is an email that waits for its sender to approve it. The enrollment owner reads the exact message and approves it in the app, on the Recipients tab of the sequence. No tool can approve it. Until then the run can be paused or stopped.';
    }

    /** @param  array<string, mixed>  $run */
    private function wayOut(array $run, bool $skippable): string
    {
        return match ($run['automation_hold']['recovery'] ?? null) {
            'skip_or_stop' => $skippable
                ? 'Nothing in the app settings changes that. Send the outcome skipped to skip this step, or stop the run.'
                : 'Nothing in the app settings changes that, and this step is required, so the run can only be stopped.',
            'retry_send' => 'The reason is under `delivery.error` of the run. Once it is fixed, the enrollment owner checks again in the app, on the Recipients tab of the sequence. Until then the run can only be stopped.',
            'confirm_change' => 'The values at enrollment, now and proposed are under `change` of the run. In the app, on the Recipients tab of the sequence, the enrollment owner confirms the change. No tool can confirm it. '
                .($skippable ? 'Send the outcome skipped to keep the value as it is now, or stop the run.' : 'Until then the run can only be stopped.'),
            'confirm_sent' => 'In the app, on the Recipients tab of the sequence, the enrollment owner marks it as sent or sends it again on purpose. No tool can do either. Until then the run can only be stopped.',
            default => 'That is settled in the app, on the Settings tab of the sequence. Until then the run can only be stopped.',
        };
    }

    /** @param  array<string, mixed>  $run */
    private function checkNeeded(array $run): string
    {
        if (is_array($run['match'] ?? null) && ($run['match']['reason'] ?? null) === 'report') {
            return 'This run needs a check: a delivery report arrived for an email of this run, and it does not clearly say that the address failed for good. The enrollment owner reads the report in the app, on the Recipients tab of the sequence. Confirming it as a bounce suppresses the address and leaves the run where it was. If it was not a bounce, resume the run and it continues where it was. Until then it takes no outcome and no pause.';
        }

        return 'This run needs a check: a possible reply or meeting arrived and nobody has confirmed it. The enrollment owner confirms it in the app, on the Recipients tab of the sequence, which ends the run. If it was not one, resume the run and it continues where it was. Until then it takes no outcome and no pause.';
    }

    /**
     * @param  list<array<string, mixed>>  $fields
     * @param  array<array-key, mixed>  $row
     * @return array{entity: ProposalEntity, display: array<string, mixed>, record: array<string, mixed>}
     */
    private function card(ProposalEntity $entity, string $name, array $fields, array $row): array
    {
        return ['entity' => $entity, 'record' => $row, 'display' => [
            'title' => $entity->createTitle(),
            'name' => $name,
            'summary' => $entity->createSummary($name),
            'record_type' => self::TYPE,
            'fields' => $fields,
        ]];
    }

    private function staleSequence(Sequence $sequence): string
    {
        return "This sequence is now at revision {$sequence->revision}. Read it with GetSequenceTool and pass that revision.";
    }

    private function revisionAfter(User $user, string $target): ?int
    {
        $save = PendingAction::query()
            ->where('workspace_id', $user->currentWorkspace->getKey())
            ->find(PlanReference::actionId($target));

        if (! $save instanceof PendingAction) {
            return null;
        }

        $record = ProposalPayload::from($save)->recordAtOrEmpty(PlanReference::index($target) ?? 0)['record'] ?? null;

        return is_array($record) && is_numeric($record['revision'] ?? null) ? (int) $record['revision'] + 1 : null;
    }

    /**
     * @param  array<array-key, mixed>  $draft
     * @return array<string, mixed>
     */
    private function stepsRow(User $user, array $draft): array
    {
        $steps = array_values(array_filter(Arr::wrap($draft['steps'] ?? []), is_array(...)));
        $ids = array_values(array_filter(array_column($steps, 'assignee_id'), is_string(...)));
        $members = $ids === [] ? [] : User::query()->memberOf($user->currentWorkspace)->whereKey($ids)->pluck('name', 'id')->all();
        $lines = [];

        foreach ($steps as $step) {
            $policy = $this->text($step['policy'] ?? 'ask');
            $assignee = $members[$step['assignee_id'] ?? null] ?? null;
            $lines[] = implode(' · ', array_filter([
                Step::describe($this->text($step['kind'] ?? null), $this->text($step['mode'] ?? 'reminder')).': '.$this->text($step['title'] ?? null),
                ($step['gap'] ?? 0) > 0 ? $this->wait($step) : null,
                $policy === 'ask' ? null : __('sequences::editor.policy').': '.__("sequences::editor.{$policy}"),
                is_string($assignee) ? __('sequences::editor.assignee').': '.$assignee : null,
            ]));
        }

        return $lines === []
            ? ['label' => __('sequences::editor.all_steps'), 'value' => __('None')]
            : CustomAttributeOptionPlan::listRow(__('sequences::editor.all_steps'), $lines);
    }

    /**
     * @param  array<array-key, mixed>  $draft
     * @return list<array{label: string, value: string}>
     */
    private function authorityRows(array $draft): array
    {
        $unattended = array_any(Arr::wrap($draft['steps'] ?? []), static fn (mixed $step): bool => is_array($step)
            && (($step['mode'] ?? 'reminder') !== 'reminder' || in_array($step['kind'] ?? null, Step::RECORD_KINDS, true)));

        return $unattended ? [['label' => __('sequences::authority.heading'), 'value' => __('sequences::authority.card')]] : [];
    }

    /**
     * @param  array<array-key, mixed>  $draft
     * @return list<array{label: string, value: string}>
     */
    private function noteRows(User $user, array $draft): array
    {
        $rows = [];

        foreach (array_values(Arr::wrap($draft['steps'] ?? [])) as $index => $step) {
            $label = __('sequences::editor.step', ['number' => $index + 1]);
            $texts = is_array($step) ? [
                $label => trim($this->text($step['notes'] ?? null)),
                $label.' · '.__('sequences::variables.subject') => trim($this->text($step['subject'] ?? null)),
                $label.' · '.__('sequences::variables.body') => PlainText::paragraphsFromHtml($this->text($step['body'] ?? null)),
                $label.' · '.__('sequences::record.changes') => $this->changesText($user, $step, $this->text($draft['timezone'] ?? 'UTC')),
            ] : [];

            foreach (array_filter($texts, static fn (string $text): bool => $text !== '') as $name => $text) {
                $rows[] = ['label' => $name, 'value' => $text];
            }
        }

        return $rows;
    }

    /** @param  array<array-key, mixed>  $step */
    private function changesText(User $user, array $step, string $zone): string
    {
        $changes = is_array($step['changes'] ?? null) ? $step['changes'] : [];
        $entity = is_string($step['entity'] ?? null) ? $step['entity'] : null;
        $listed = $this->changes->listed($user->currentWorkspace->getKey(), new Step('', 'update', '', entity: $entity, changes: $changes), $zone);

        return implode(', ', array_map(static fn (array $field): string => $field['label'].': '.($field['text'] ?? __('sequences::record.cleared')), $listed));
    }

    /**
     * @param  array<string, mixed>  $preview
     * @return list<array{label: string, value: string}>
     */
    private function messageRows(array $preview): array
    {
        $rows = [];
        $messages = Arr::wrap($preview['messages'] ?? []);

        foreach (array_values(Arr::wrap($preview['steps'])) as $index => $step) {
            $message = is_array($step) ? ($messages[$step['id'] ?? ''] ?? null) : null;
            $label = __('sequences::editor.step', ['number' => $index + 1]);
            $texts = is_array($message) ? [
                $label.' · '.__('sequences::variables.subject') => trim($this->text($message['subject'] ?? null)),
                $label.' · '.__('sequences::variables.body') => PlainText::paragraphsFromHtml($this->text($message['body'] ?? null)),
            ] : [];

            foreach (array_filter($texts, static fn (string $text): bool => $text !== '') as $name => $text) {
                $rows[] = ['label' => $name, 'value' => $text];
            }
        }

        return $rows;
    }

    /** @param  array<array-key, mixed>  $step */
    private function wait(array $step): string
    {
        return __('sequences::editor.wait').' '.$this->text($step['gap'] ?? 0).' '.__('sequences::editor.'.$this->text($step['unit'] ?? 'calendar'));
    }

    /** @param  array<array-key, mixed>  $draft */
    private function schedule(array $draft): string
    {
        $monday = Date::parse('2024-01-01');
        $days = array_map(
            static fn (mixed $day): string => $monday->addDays(is_int($day) ? $day - 1 : 0)->isoFormat('ddd'),
            is_array($draft['days'] ?? null) ? $draft['days'] : [],
        );

        return implode(' · ', array_filter([
            implode(', ', $days),
            $this->text($draft['starts_at'] ?? null).' - '.$this->text($draft['ends_at'] ?? null),
            $this->text($draft['timezone'] ?? null),
        ]));
    }

    /**
     * The trigger new matches go through and the state a read reports for it, where a draft only says it stays off.
     *
     * @param  array<string, mixed>  $row
     */
    private function entryState(User $user, array $row): ?string
    {
        $published = data_get($row, 'published.trigger');
        $note = data_get($row, 'entry.note');
        $trigger = is_array($published) ? rescue(static fn (): Trigger => Trigger::from($published), report: false) : null;

        return $trigger instanceof Trigger && is_string($note) ? $trigger->summary($user->currentWorkspace->id).'. '.$note : null;
    }

    /** @param  array<array-key, mixed>  $draft */
    private function entry(User $user, array $draft): string
    {
        $trigger = is_array($draft['trigger'] ?? null) ? rescue(static fn (): Trigger => Trigger::from($draft['trigger']), report: false) : null;

        return $trigger instanceof Trigger
            ? $trigger->summary($user->currentWorkspace->id).'. '.__('sequences::trigger.card_off')
            : (string) __('sequences::trigger.state_none');
    }

    /** @param  array<array-key, mixed>  $draft */
    private function exits(User $user, array $draft): string
    {
        $chosen = array_filter(Arr::wrap($draft['exit_stages'] ?? []), is_string(...));
        $stages = $chosen === [] ? [] : array_intersect_key($this->stages->names($user->currentWorkspace), array_flip($chosen));

        return implode(' · ', array_filter([
            __('sequences::editor.exit_reply'),
            ($draft['exit_on_meeting'] ?? false) === true ? __('sequences::editor.exit_meeting') : null,
            $stages === [] ? null : __('sequences::editor.exit_stage').': '.implode(', ', $stages),
        ]));
    }

    private function date(User $user, mixed $value): string
    {
        return is_string($value) && $value !== ''
            ? Date::parse($value)->setTimezone($user->effectiveTimezone())->isoFormat('ddd, D MMM YYYY HH:mm')
            : '';
    }

    private function translated(string $prefix, mixed $value): string
    {
        $value = $this->text($value);

        return Lang::has($prefix.$value) ? __($prefix.$value) : $value;
    }

    /** @param  array<string, mixed>  $row */
    private function revision(array $row): int
    {
        return is_numeric($row['revision'] ?? null) ? (int) $row['revision'] : -1;
    }

    private function text(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }
}
