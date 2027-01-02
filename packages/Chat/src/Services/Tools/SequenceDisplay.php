<?php

declare(strict_types=1);

namespace Relaticle\Chat\Services\Tools;

use App\Models\User;
use App\Support\PlainText;
use Closure;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Relaticle\Chat\Enums\PendingActionOperation;
use Relaticle\Chat\Enums\ProposalEntity;
use Relaticle\Chat\Models\PendingAction;
use Relaticle\Chat\Support\PlanReference;
use Relaticle\Chat\Support\ProposalPayload;
use Relaticle\Chat\Support\RecordNameResolver;
use Relaticle\Sequences\Data\Definition;
use Relaticle\Sequences\Data\SequenceOperation;
use Relaticle\Sequences\Data\Step;
use Relaticle\Sequences\Data\Trigger;
use Relaticle\Sequences\Data\Variable;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Models\Sequence;
use Relaticle\Sequences\Queries\PlanTermsQuery;
use Relaticle\Sequences\Queries\RecordChangesQuery;
use Relaticle\Sequences\Queries\RunRefusalQuery;
use Relaticle\Sequences\Queries\SequenceReportQuery;
use Relaticle\Sequences\Queries\SequencesQuery;
use Relaticle\Sequences\Queries\StageOptionsQuery;
use Relaticle\Sequences\Queries\VariableValuesQuery;
use Symfony\Component\HttpKernel\Exception\HttpException;

final readonly class SequenceDisplay
{
    private const string TYPE = 'sequence';

    private const array BLANK_STEP = ['kind' => 'task', 'title' => '', 'gap' => 0];

    public function __construct(
        private SequencesQuery $query,
        private RecordNameResolver $names,
        private StageOptionsQuery $stages,
        private RecordChangesQuery $changes,
        private RunRefusalQuery $refusals,
        private VariableValuesQuery $variables,
        private PlanTermsQuery $terms,
    ) {}

    /**
     * @param  array<string, mixed>  $row
     * @return array{entity: ProposalEntity, display: array<string, mixed>, record: array<string, mixed>}|string
     */
    public function proposal(User $user, string $operation, array $row): array|string
    {
        try {
            $this->query->requirePlan($user, $operation, $row);

            return match ($operation) {
                SequenceOperation::SAVE => $this->save($user, $row),
                SequenceOperation::PUBLISH => $this->publish($user, $row),
                SequenceOperation::ENROLL => $this->enroll($user, $row),
                SequenceOperation::MANAGE => $this->manage($user, $row),
                default => $this->update($user, $row),
            };
        } catch (ValidationException|ModelNotFoundException|HttpException $exception) {
            return SequenceOperation::errorText($exception);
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

        [$title, $core, $columns, $cells] = $this->table($user, $operation);
        $total = $result['total'] ?? count($rows);
        $cells = array_map($cells, $rows);
        $sequences = array_unique(array_column($cells, 'sequence'));

        if (count($sequences) === 1 && $total === count($rows)) {
            $title .= ' · '.$sequences[0];
            unset($columns['sequence']);
        }

        return [
            'block' => 'records_table',
            'title' => $title,
            'type' => self::TYPE,
            'core' => $core,
            'columns' => array_map(static fn (string $key, string $label): array => ['key' => $key, 'label' => $label], array_keys($columns), $columns),
            'rows' => array_map(fn (array $row, array $cells, int $index): array => [
                'id' => $this->text($row['id'] ?? null) ?: "row-{$index}",
                ...(is_string($row['url'] ?? null) ? ['url' => $row['url']] : []),
                ...array_filter(['type' => $this->text($row['target_type'] ?? null) ?: $this->targetType($row['record'] ?? null)]),
                'cells' => $cells,
            ], $rows, $cells, array_keys($rows)),
            'total' => $total,
            'from' => $result['from'] ?? ($rows === [] ? 0 : 1),
        ];
    }

    /** @return array{string, string, array<string, string>, Closure(array<string, mixed>): array<string, string>} */
    private function table(User $user, string $operation): array
    {
        return match ($operation) {
            SequenceOperation::LIST => [
                __('sequences::sequences.title'),
                'name',
                ['name' => __('sequences::sequences.name'), 'status' => __('sequences::sequences.status'), 'enrollment' => __('sequences::editor.enrollment')],
                fn (array $row): array => ['name' => $this->text($row['name'] ?? null), ...$this->statusCells($row)],
            ],
            SequenceOperation::PREVIEW => [
                __('sequences::editor.preview'),
                'name',
                ['name' => __('Record'), 'disposition' => __('sequences::sequences.status'), 'first' => __('sequences::editor.first_starts'), 'sequence' => __('sequences::enroll.sequence')],
                fn (array $row): array => [
                    'name' => $this->text($row['name'] ?? null),
                    'disposition' => $this->translated('sequences::enroll.verdicts.', $row['disposition'] ?? null),
                    'first' => $this->date($user, Arr::first(Arr::wrap($row['dates'] ?? []))),
                    'sequence' => $this->text($row['sequence'] ?? null),
                ],
            ],
            default => [
                Str::ucfirst(ProposalEntity::SequenceEnrollment->plural(2)),
                'target',
                ['target' => __('Record'), 'state' => __('sequences::sequences.status'), 'step' => __('sequences::progress.current'), 'planned' => __('sequences::progress.planned'), 'sequence' => __('sequences::enroll.sequence')],
                fn (array $row): array => [
                    'target' => $this->text($row['target'] ?? null),
                    'state' => is_string($row['state'] ?? null) ? Enrollment::stateLabel($row['state']) : '',
                    'step' => ($row['ended'] ?? false) === true ? '' : $this->text(data_get($row, 'step.title')),
                    'planned' => ($row['ended'] ?? false) === true ? '' : $this->date($user, $row['planned_at'] ?? null),
                    'sequence' => $this->text($row['name'] ?? null),
                ],
            ],
        };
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
                $this->stepsRow($user, $draft),
                ['label' => __('sequences::editor.schedule'), 'value' => $this->schedule($draft), 'type' => 'text'],
                ['label' => __('sequences::trigger.heading'), 'value' => $this->entryState($user, $row) ?? $this->entry($user, $draft), 'type' => 'text'],
                ['label' => __('sequences::editor.exits'), 'value' => $this->exits($user, $draft), 'type' => 'text'],
                ...array_map(static fn (array $field): array => [...$field, 'type' => 'text'], $this->emailRows($draft)),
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
            $texts = array_map(static fn (array $total): string => $total['label']."\u{A0}".(($total['events'] ?? $total['runs']) === $total['runs']
                ? $total['runs']
                : trans_choice('sequences::report.in_runs', $total['runs'], ['events' => $total['events']])), $shown);

            return $texts === [] ? (string) __('None') : implode(' · ', $texts);
        };
        $runs = is_int($row['runs'] ?? null) ? $row['runs'] : 0;
        $opened = is_int($row['opened'] ?? null) ? $row['opened'] : $runs;
        $proposals = is_int($row['proposals'] ?? null) ? $row['proposals'] : 0;

        return [
            'block' => 'record_card',
            'title' => __('sequences::report.heading').' · '.$this->text($row['name'] ?? null),
            'type' => self::TYPE,
            'url' => is_string($row['url'] ?? null) ? $row['url'] : null,
            'fields' => [
                ['label' => __('sequences::insights.chart_started'), 'value' => trans_choice('sequences::report.'.($opened === $runs ? 'total' : 'opened'), $runs, ['count' => $runs, 'opened' => $opened]), 'type' => 'text'],
                ...$this->rates($row),
                ['label' => __('sequences::sequences.status'), 'value' => $line($row['statuses'] ?? [], 'runs'), 'type' => 'text'],
                ['label' => __('sequences::report.recorded'), 'value' => $line($row['events'] ?? [], 'events'), 'type' => 'text'],
                ['label' => __('sequences::report.ended'), 'value' => $line($row['exits'] ?? [], 'runs'), 'type' => 'text'],
                ...($proposals > 0 ? [['label' => __('sequences::report.proposals'), 'value' => (string) $proposals, 'type' => 'text']] : []),
            ],
        ];
    }

    /**
     * A rate nobody can have yet is left out, and a reply rate without a mailbox says why it is missing.
     *
     * @param  array<string, mixed>  $row
     * @return list<array{label: string, value: string, type: string}>
     */
    private function rates(array $row): array
    {
        $fields = [];
        foreach (['reply_rate', 'contact_rate'] as $key) {
            $rate = $row[$key] ?? null;
            $percent = is_array($rate) && is_int($rate['count'] ?? null) && is_int($rate['of'] ?? null) ? SequenceReportQuery::percent($rate) : null;
            $value = match (true) {
                $percent !== null => $percent.'% · '.trans_choice("sequences::insights.$key", $rate['of'], ['count' => $rate['count'], 'of' => $rate['of']]),
                $rate === null && array_key_exists($key, $row) => (string) __('sequences::insights.no_mailbox'),
                default => null,
            };
            if ($value !== null) {
                $fields[] = ['label' => (string) __("sequences::insights.{$key}_label"), 'value' => $value, 'type' => 'text'];
            }
        }

        return $fields;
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

        $definition = SequenceOperation::draft($user, $sequence, $row);
        $draft = $definition->toArray();
        $name = trim($this->text($row['name']));

        if ($sequence instanceof Sequence) {
            $changes = $this->changeRows($user, $sequence, $name, $draft);

            return $changes === []
                ? 'The saved draft already says exactly this, so there is nothing to propose.'
                : $this->card(ProposalEntity::Sequence, $name, [...$this->named($user, $changes, $draft), ...$this->authorityRows($definition)], $row);
        }

        return $this->card(ProposalEntity::Sequence, $name, [['label' => __('sequences::sequences.name'), 'value' => $name], ...$this->draftRows($user, $definition)], $row);
    }

    /** @return list<array<string, mixed>> */
    private function draftRows(User $user, Definition $definition): array
    {
        $draft = $definition->toArray();

        return [
            $this->stepsRow($user, $draft),
            ...$this->named($user, $this->noteRows($user, $draft), $draft),
            ['label' => __('sequences::editor.schedule'), 'value' => $this->schedule($draft)],
            ['label' => __('sequences::trigger.heading'), 'value' => $this->entry($user, $draft)],
            ['label' => __('sequences::editor.exits'), 'value' => $this->exits($user, $draft)],
            ...$this->emailRows($draft),
            ...$this->authorityRows($definition),
        ];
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
                ? $this->toggle($user, $row, $accepts === true)
                : 'A sequence saved in this turn has no published version yet. Publish it in this call, or leave it as a draft.';
        }

        if ($target !== null) {
            $linked = $this->names->name($id, Sequence::class, $user->currentWorkspace);
            $saved = $this->savedRecord($user, $target);
            $expected = is_numeric($saved['revision'] ?? null) ? (int) $saved['revision'] + 1 : null;

            return $expected !== null && $expected !== $this->revision($row)
                ? "The save step this refers to leaves the sequence at revision {$expected}. Pass revision {$expected}."
                : $this->card(ProposalEntity::SequencePublication, $this->text($saved['name'] ?? null) ?: $linked, [['label' => __('sequences::enroll.sequence'), 'value' => $linked], ...$enrollment], $row);
        }

        $sequence = $this->query->find($user, $id);

        $deleted = array_diff($sequence->draft->exitStages, array_keys($this->stages->names($user->currentWorkspace)));

        return $this->blocked($user, $sequence, $row)
            ?? ($sequence->draft->steps === [] ? (string) __('sequences::editor.empty') : null)
            ?? ($deleted === [] ? null : (string) __('sequences::editor.invalid_stage', ['input' => implode(', ', $deleted)]))
            ?? $this->card(ProposalEntity::SequencePublication, $sequence->name, [...$this->draftRows($user, $sequence->draft), ...$enrollment], $row);
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array{entity: ProposalEntity, display: array<string, mixed>, record: array<string, mixed>}|string
     */
    private function toggle(User $user, array $row, bool $accepts): array|string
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
                ['label' => __('sequences::editor.enrollment'), 'old' => __('sequences::editor.'.($accepts ? 'disabled' : 'enabled')), 'new' => __('sequences::editor.'.($accepts ? 'enabled' : 'disabled'))],
                ['label' => __('sequences::sequences.status'), 'value' => $this->statusCells($this->query->sequence($sequence))['status']],
            ], $row);
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array{entity: ProposalEntity, display: array<string, mixed>, record: array<string, mixed>}|string
     */
    private function manage(User $user, array $row): array|string
    {
        $sequence = $this->query->find($user, $this->text($row['sequence_id']));
        $stops = ($row['stop_runs'] ?? false) === true;
        [$entity, $allowed, $pointless] = match ($row['command']) {
            'duplicated' => [ProposalEntity::SequenceCopy, $user->can('create', Sequence::class), null],
            'archived' => [ProposalEntity::SequenceArchiving, $user->can('update', $sequence), $sequence->archived_at !== null && ! $stops ? 'This sequence is already archived.' : null],
            'deleted' => [ProposalEntity::SequenceDeletion, $user->can('delete', $sequence), $sequence->published_version_id === null ? null : (string) __('sequences::library.delete_published')],
            default => [ProposalEntity::SequenceRestoring, $user->can('update', $sequence), $sequence->archived_at === null ? 'This sequence is not archived.' : null],
        };
        $refusal = match (true) {
            ! $allowed => (string) __('sequences::work.denied'),
            $sequence->revision !== $this->revision($row) => $this->staleSequence($sequence),
            default => $pointless,
        };
        $open = $row['command'] === 'archived' ? Enrollment::query()->visibleTo($user)->where('sequence_id', $sequence->id)->whereNull('ended_at')->count() : 0;

        return $refusal ?? $this->card($entity, $sequence->name, array_values(array_filter([
            $row['command'] === 'duplicated' ? ['label' => __('sequences::library.copy'), 'value' => $sequence->copyName()] : null,
            $open === 0 ? null : ['label' => __('sequences::sequences.runs'), 'value' => trans_choice('sequences::library.'.($stops ? 'people_stop' : 'people_go_on'), $open)],
        ])), $row);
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
        $steps = array_map(Step::from(...), array_filter(Arr::wrap($preview['steps']), is_array(...)));
        $alone = array_filter($steps, static fn (Step $step): bool => $step->isUnattended());

        $card = $this->card(ProposalEntity::SequenceEnrollment, $name, [
            ['label' => __('sequences::enroll.sequence'), 'value' => $this->text($preview['sequence'])],
            ...$this->audienceRows($user, $preview, $record, array_any($alone, static fn (Step $step): bool => $step->kind === 'email')),
            ...array_map(static fn (string $notice): array => ['label' => __('sequences::enroll.notice'), 'value' => $notice], $notices),
            ...($alone === [] ? [] : [['label' => __('sequences::authority.card_enroll'), 'value' => implode(', ', array_map(static fn (Step $step): string => $step->label().': '.$step->title, $alone))]]),
            $this->stepsRow($user, $preview, array_values(Arr::wrap($preview['dates']))),
            ...$this->enrollStepRows($user, $preview),
        ], $record, $this->targetType($record) ?: self::TYPE);
        if (array_any($alone, static fn (Step $step): bool => $step->mode === 'automatic')) {
            $card['display']['sends_alone'] = true;
        }

        return $card;
    }

    /**
     * @param  array<string, mixed>  $preview
     * @param  array<array-key, mixed>  $record
     * @return list<array<string, mixed>>
     */
    private function audienceRows(User $user, array $preview, array $record, bool $sends): array
    {
        $target = $this->text($record['target'] ?? null);
        $recipient = $this->text($record['recipient_id'] ?? null);
        $source = $this->text($record['source_id'] ?? null);
        $mailbox = is_string($record['mailbox_id'] ?? null) ? $record['mailbox_id'] : null;
        $sender = $mailbox !== null || $sends
            ? $this->terms->mailbox($user->currentWorkspace->id, $this->text($record['owner_id'] ?? null), $mailbox)?->email_address : null;

        return array_values(array_filter([
            $target === $this->text($record['source_type'] ?? null).':'.$source ? null
                : ['label' => __('sequences::enroll.followed'), 'value' => $this->text(Arr::get($preview, "targets.{$target}"))],
            in_array($recipient, ['', $source], true) ? null
                : ['label' => __('sequences::enroll.recipient'), 'value' => $this->text(Arr::get($preview, "people.{$recipient}"))],
            is_string($record['address'] ?? null) ? ['label' => __('sequences::enroll.to_address'), 'value' => $record['address'] ?: __('sequences::enroll.address')] : null,
            ['label' => __('sequences::editor.owner'), 'value' => $this->text($preview['owner'])],
            $sender === null ? null : ['label' => __('sequences::bulk.send_from'), 'value' => $sender],
            is_string($record['restart_after'] ?? null) ? ['label' => __('sequences::progress.restart'), 'value' => __('sequences::enroll.restarts')] : null,
            $preview['overlap'] === true ? ['label' => __('sequences::progress.pending'), 'value' => __('sequences::progress.overlap')] : null,
        ]));
    }

    /**
     * @param  array<string, mixed>  $preview
     * @return list<array<string, mixed>>
     */
    private function enrollStepRows(User $user, array $preview): array
    {
        $definition = $this->query->find($user, $this->text($preview['sequence_id']))->publishedVersion?->definition;
        $published = $definition?->toArray()['steps'] ?? [];
        $messages = Arr::wrap($preview['messages'] ?? []);
        $rows = [];

        foreach (array_values(array_filter(Arr::wrap($preview['steps']), is_array(...))) as $index => $step) {
            $label = __('sequences::editor.step', ['number' => $index + 1]);
            $original = is_array($published[$index] ?? null) ? $published[$index] : $step;

            foreach ([
                [$label.' · '.__('sequences::editor.title'), $this->text($original['title'] ?? null), $this->text($step['title'] ?? null)],
                [$label, $this->wait($original), $this->wait($step)],
                [$label.' · '.__('sequences::editor.instructions'), $this->text($original['notes'] ?? null), $this->text($step['notes'] ?? null)],
            ] as [$heading, $old, $new]) {
                $rows[] = $this->changed($heading, $old, $new, $old, $new);
            }

            $message = $messages[$step['id'] ?? ''] ?? null;
            $texts = $this->stepTexts($user, [
                ...Arr::only($step, ['kind', 'entity', 'changes']),
                ...(is_array($message) ? Arr::only($message, ['subject', 'body']) : []),
            ], $label, $definition->timezone ?? 'UTC');

            foreach (array_filter($texts, static fn (string $text): bool => $text !== '') as $name => $text) {
                $rows[] = $this->ownLine($name, $text);
            }
        }

        return array_values(array_filter($rows));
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

        $refusal = $this->refusals->find($user, $run, $row);

        if ($refusal !== null) {
            return $refusal;
        }

        $command = $this->text($row['command']);
        $assignee = is_string($row['assignee_id'] ?? null)
            ? User::query()->memberOf($user->currentWorkspace)->whereKey($row['assignee_id'])->value('name')
            : null;
        $name = $this->text($run['target'] ?? null);
        $check = $command === 'resumed' && is_array($run['match'] ?? null) ? $this->text($run['match']['kind'] ?? null) : null;

        $card = $this->card(ProposalEntity::SequenceRunUpdate, $name, array_values(array_filter([
            ['label' => __('sequences::enroll.sequence'), 'value' => $this->text($run['name'] ?? null)],
            ['label' => __('sequences::progress.current'), 'value' => $this->text(is_array($run['step'] ?? null) ? ($run['step']['title'] ?? null) : null)],
            $command === 'opted_out' ? ['label' => __('sequences::enroll.to_address'), 'value' => $this->text($run['address'] ?? null)] : null,
            $check === null ? null : ['label' => __("sequences::progress.match_$check"), 'value' => __('sequences::progress.match_dismissed')],
            is_string($row['at'] ?? null) && $check === null ? ['label' => __('When'), 'value' => $this->date($user, $row['at'])] : null,
            is_string($row['reason'] ?? null) ? ['label' => __('sequences::work.reason'), 'value' => $row['reason']] : null,
            is_string($assignee) ? ['label' => __('sequences::editor.assignee'), 'value' => $assignee] : null,
        ])), $row);
        $card['display'] = [
            ...$card['display'],
            'record_type' => $this->text($run['target_type'] ?? null) ?: self::TYPE,
            'verb' => __("sequences::work.{$command}").':',
            'confirm' => __("sequences::work.{$command}"),
            'done' => __("sequences::progress.{$command}").':',
        ];

        return $card;
    }

    /**
     * @param  list<array<string, mixed>>  $fields
     * @param  array<array-key, mixed>  $row
     * @return array{entity: ProposalEntity, display: array<string, mixed>, record: array<string, mixed>}
     */
    private function card(ProposalEntity $entity, string $name, array $fields, array $row, string $type = self::TYPE): array
    {
        return ['entity' => $entity, 'record' => $row, 'display' => [
            'title' => $entity->createTitle(),
            'name' => $name,
            'summary' => $entity->createSummary($name),
            'record_type' => $type,
            'confirm' => $entity->action(PendingActionOperation::Create),
            'fields' => $fields,
        ]];
    }

    private function targetType(mixed $record): string
    {
        return Str::before($this->text(data_get($record, 'target') ?? data_get($record, 'source_type')), ':');
    }

    private function staleSequence(Sequence $sequence): string
    {
        return "This sequence is now at revision {$sequence->revision}. Read it with GetSequenceTool and pass that revision.";
    }

    /** @return array<array-key, mixed> */
    private function savedRecord(User $user, string $target): array
    {
        $save = PendingAction::query()
            ->where('workspace_id', $user->currentWorkspace->getKey())
            ->find(PlanReference::actionId($target));

        $record = $save instanceof PendingAction
            ? ProposalPayload::from($save)->recordAtOrEmpty(PlanReference::index($target) ?? 0)['record'] ?? null
            : null;

        return is_array($record) ? $record : [];
    }

    /**
     * @param  array<array-key, mixed>  $draft
     * @param  list<mixed>  $dates
     * @return array<string, mixed>
     */
    private function stepsRow(User $user, array $draft, array $dates = []): array
    {
        $lines = $this->stepLines($user, array_values(array_filter(Arr::wrap($draft['steps'] ?? []), is_array(...))), $dates);

        return $lines === []
            ? ['label' => __('sequences::progress.steps'), 'value' => __('None')]
            : $this->listed(__('sequences::progress.steps'), $lines);
    }

    /**
     * @param  list<array<array-key, mixed>>  $steps
     * @param  list<mixed>  $dates
     * @return list<string>
     */
    private function stepLines(User $user, array $steps, array $dates = []): array
    {
        $ids = array_values(array_filter(array_column($steps, 'assignee_id'), is_string(...)));
        $members = $ids === [] ? [] : User::query()->memberOf($user->currentWorkspace)->whereKey($ids)->pluck('name', 'id')->all();

        return array_map(function (array $step, int $index) use ($user, $dates, $members): string {
            $policy = $this->text($step['policy'] ?? 'expire');
            $assignee = $members[$step['assignee_id'] ?? null] ?? null;

            return implode("\n", array_filter([$this->stepName($step), implode(' · ', array_filter([
                match (true) {
                    isset($dates[$index]) => $this->date($user, $dates[$index]),
                    ($step['gap'] ?? 0) > 0 => $this->wait($step),
                    default => null,
                },
                $policy === 'expire' ? null : __('sequences::editor.policy').': '.__("sequences::editor.{$policy}"),
                is_string($assignee) ? __('sequences::editor.assignee').': '.$assignee : null,
            ]))]));
        }, $steps, array_keys($steps));
    }

    /**
     * @param  list<string>  $lines
     * @return array{label: string, value: string, type: 'steps', values: list<string>}
     */
    private function listed(string $label, array $lines): array
    {
        return ['label' => $label, 'value' => str_replace("\n", ' · ', implode(', ', $lines)), 'type' => 'steps', 'values' => $lines];
    }

    /** @return list<array{label: string, value: string}> */
    private function authorityRows(Definition $draft): array
    {
        return $draft->isUnattended() ? [['label' => __('sequences::authority.heading'), 'value' => __('sequences::authority.card')]] : [];
    }

    /**
     * @param  array<array-key, mixed>  $draft
     * @return list<array{label: string, value: string}>
     */
    private function noteRows(User $user, array $draft): array
    {
        $rows = [];

        foreach (array_values(Arr::wrap($draft['steps'] ?? [])) as $index => $step) {
            $texts = is_array($step) ? $this->stepTexts($user, $step, __('sequences::editor.step', ['number' => $index + 1]), $this->text($draft['timezone'] ?? 'UTC')) : [];

            foreach (array_filter($texts, static fn (string $text): bool => $text !== '') as $name => $text) {
                $rows[] = $this->ownLine($name, $text);
            }
        }

        return $rows;
    }

    /**
     * Variables read as the editor names them. One the workspace no longer has keeps its code.
     *
     * @param  list<array<string, mixed>>  $rows
     * @param  array<array-key, mixed>  $draft
     * @return list<array<string, mixed>>
     */
    private function named(User $user, array $rows, array $draft): array
    {
        $positions = array_flip(array_column(Arr::wrap($draft['steps'] ?? []), 'id'));
        $instructions = array_column(array_merge(...array_map(static fn (mixed $step): array => Arr::wrap(data_get($step, 'prompts')), array_values(Arr::wrap($draft['steps'] ?? [])))), 'instruction', 'id');
        $label = function (array $match) use ($user, $positions, $instructions): string {
            $path = $match[1];
            $position = $positions[explode('.', $path)[1]] ?? null;
            $name = Variable::describe($path, $instructions[substr($path, 3)] ?? (once(fn (): array => $this->variables->catalog($user->currentWorkspace))[$path] ?? null)?->label, $position === null ? null : $position + 1);
            $fallback = trim($match[2] ?? '');

            return $name === '{{'.$path.'}}' ? $match[0] : '['.$name.($fallback === '' ? '' : ' | '.$fallback).']';
        };

        return array_map(static fn (array $row): array => array_map(
            static fn (mixed $value): mixed => is_string($value) ? preg_replace_callback(Variable::TOKEN, $label, $value) : $value,
            $row,
        ), $rows);
    }

    /**
     * @param  array<array-key, mixed>  $step
     * @return array<string, string>
     */
    private function stepTexts(User $user, array $step, string $label, string $zone): array
    {
        return [
            $label.' · '.__('sequences::editor.instructions') => trim($this->text($step['notes'] ?? null)),
            $label.' · '.__('sequences::variables.subject') => trim($this->text($step['subject'] ?? null)),
            $label.' · '.__('sequences::variables.body') => PlainText::paragraphsFromHtml($this->text($step['body'] ?? null)),
            $label.' · '.__('sequences::record.changes') => $this->changesText($user, $step, $zone),
        ];
    }

    /**
     * Only what the save changes, so the card never buries one new sentence in fifty unchanged steps.
     *
     * @param  array<array-key, mixed>  $draft
     * @return list<array<string, mixed>>
     */
    private function changeRows(User $user, Sequence $sequence, string $name, array $draft): array
    {
        $saved = $sequence->draft->toArray();
        $before = array_column($saved['steps'], null, 'id');
        $after = array_column(Arr::wrap($draft['steps']), null, 'id');
        $rows = $sequence->name === $name ? [] : [['label' => __('sequences::sequences.name'), 'old' => $sequence->name, 'new' => $name]];

        foreach (array_keys($after) as $index => $id) {
            $label = __('sequences::editor.step', ['number' => $index + 1]);
            $isNew = ! isset($before[$id]);
            $old = $this->stepFacts($user, $label, $before[$id] ?? self::BLANK_STEP, $this->text($saved['timezone']));
            $facts = $this->stepFacts($user, $label, $after[$id], $this->text($draft['timezone']));

            if ($isNew) {
                $rows[] = $this->ownLine(__('sequences::editor.step_added', ['number' => $index + 1]), str_replace("\n", ' · ', $this->stepLines($user, [$after[$id]])[0]));
                $facts = Arr::only($facts, ['notes', 'subject', 'body', 'changes']);
            }

            foreach ($facts as $fact => [$heading, $raw, $text]) {
                $rows[] = $this->changed($heading, $old[$fact][1], $raw, $isNew ? '' : $old[$fact][2], $text);
            }
        }

        foreach (array_keys($before) as $index => $id) {
            if (! isset($after[$id])) {
                $rows[] = $this->ownLine(__('sequences::editor.step_removed', ['number' => $index + 1]), $this->stepName($before[$id]));
            }
        }

        if (array_keys(array_intersect_key($before, $after)) !== array_keys(array_intersect_key($after, $before))) {
            $rows[] = $this->listed(__('sequences::editor.step_order'), array_map($this->stepName(...), array_values($after)));
        }

        foreach ([
            [__('sequences::editor.schedule'), ['days', 'starts_at', 'ends_at', 'timezone'], $this->schedule(...)],
            [__('sequences::trigger.heading'), ['trigger'], fn (array $side): string => $this->entry($user, $side)],
            [__('sequences::editor.exits'), ['exit_on_meeting', 'exit_stages'], fn (array $side): string => $this->exits($user, $side)],
            [__('sequences::mail.settings.heading'), ['one_conversation', 'signature', 'unsubscribe'], $this->emails(...)],
        ] as [$label, $keys, $describe]) {
            $rows[] = $this->changed($label, Arr::only($saved, $keys), Arr::only($draft, $keys), $describe($saved), $describe($draft));
        }

        return array_values(array_filter($rows));
    }

    /**
     * @param  array<array-key, mixed>  $step
     * @return array<string, array{string, mixed, string}>
     */
    private function stepFacts(User $user, string $label, array $step, string $zone): array
    {
        $assignee = $step['assignee_id'] ?? null;
        $member = $assignee === null
            ? __('sequences::editor.owner')
            : (once(fn (): array => User::query()->memberOf($user->currentWorkspace)->pluck('name', 'id')->all())[$assignee] ?? __('sequences::sequences.former_member'));
        $facts = [
            'title' => [$label.' · '.__('sequences::editor.title'), $this->text($step['title'] ?? null), $this->text($step['title'] ?? null)],
            'mode' => [$label.' · '.__('sequences::editor.mode'), [$step['kind'] ?? null, $step['mode'] ?? 'reminder'], Step::describe($this->text($step['kind'] ?? null), $this->text($step['mode'] ?? 'reminder'))],
            'wait' => [$label, $this->wait($step), $this->wait($step)],
            'policy' => [$label.' · '.__('sequences::editor.policy'), $step['policy'] ?? 'expire', __('sequences::editor.'.$this->text($step['policy'] ?? 'expire'))],
            'assignee' => [$label.' · '.__('sequences::editor.assignee'), $assignee, $this->text($member)],
        ];

        foreach (array_combine(['notes', 'subject', 'body', 'changes'], array_chunk($this->stepTexts($user, $step, $label, $zone), 1, true)) as $field => $text) {
            $facts[$field] = [key($text), $step[$field] ?? '', current($text)];
        }

        return $facts;
    }

    /**
     * A row that keeps its place among the texts of its step, however short it is.
     *
     * @return array{label: string, value: string, type: 'block'}
     */
    private function ownLine(string $label, string $value): array
    {
        return ['label' => $label, 'value' => $value, 'type' => 'block'];
    }

    /**
     * A change that reads the same, such as bold text or a trigger option, still says that something changed.
     *
     * @return array<string, string>|null
     */
    private function changed(string $label, mixed $before, mixed $after, string $old, string $new): ?array
    {
        return match (true) {
            $before === $after, $old === '' && $new === '' => null,
            $old === $new => $this->ownLine($label, trim($new.' '.__('sequences::editor.details_changed'))),
            $old === '' => $this->ownLine($label, $new),
            default => ['label' => $label, 'old' => $old, 'new' => $new === '' ? __('None') : $new, 'type' => 'block'],
        };
    }

    /** @param  array<array-key, mixed>  $step */
    private function stepName(array $step): string
    {
        return Step::describe($this->text($step['kind'] ?? null), $this->text($step['mode'] ?? 'reminder')).': '.$this->text($step['title'] ?? null);
    }

    /** @param  array<array-key, mixed>  $step */
    private function changesText(User $user, array $step, string $zone): string
    {
        $changes = is_array($step['changes'] ?? null) ? $step['changes'] : [];
        $entity = is_string($step['entity'] ?? null) ? $step['entity'] : null;
        $listed = $this->changes->listed($user->currentWorkspace->getKey(), new Step('', 'update', '', entity: $entity, changes: $changes), $zone);

        return implode(', ', array_map(static fn (array $field): string => $field['label'].': '.($field['text'] ?? __('sequences::record.cleared')), $listed));
    }

    /** @param  array<array-key, mixed>  $step */
    private function wait(array $step): string
    {
        return Step::describeWait((int) $this->text($step['gap'] ?? 0), $this->text($step['unit'] ?? 'calendar'));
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
            $this->text($draft['starts_at'] ?? null)."\u{A0}-\u{A0}".$this->text($draft['ends_at'] ?? null),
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

    /**
     * @param  array<array-key, mixed>  $draft
     * @return list<array{label: string, value: string}>
     */
    private function emailRows(array $draft): array
    {
        return in_array('email', array_column(Arr::wrap($draft['steps'] ?? []), 'kind'), true)
            ? [['label' => __('sequences::mail.settings.heading'), 'value' => $this->emails($draft)]]
            : [];
    }

    /** @param  array<array-key, mixed>  $draft */
    private function emails(array $draft): string
    {
        return implode(' · ', array_filter([
            ($draft['one_conversation'] ?? true) === true ? (string) __('sequences::mail.settings.conversation') : null,
            ($draft['signature'] ?? true) === true ? (string) __('sequences::mail.settings.signature') : null,
            __('sequences::mail.settings.unsubscribe').': '.__('sequences::mail.unsubscribe.'.$this->text($draft['unsubscribe'] ?? 'default')),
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
