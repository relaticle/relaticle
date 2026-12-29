<?php

declare(strict_types=1);

namespace Relaticle\Chat\Services;

use Illuminate\Support\Arr;
use Relaticle\Chat\Enums\PendingActionOperation;
use Relaticle\Chat\Enums\ProposalEntity;
use Relaticle\Chat\Models\PendingAction;
use Relaticle\Chat\Queries\ProposalRepeatsQuery;
use Relaticle\Chat\Support\AttributeIcon;
use Relaticle\Chat\Support\PlanReference;
use Relaticle\Chat\Support\ProposalConflictNotice;
use Relaticle\Chat\Support\ProposalLabel;
use Relaticle\Chat\Support\ProposalPayload;
use Relaticle\Chat\Support\RecordChipRenderer;
use Relaticle\Chat\Support\RecordNameResolver;

/**
 * Everything the approval card shows, so neither its Blade view nor its React view decides what a proposal means.
 */
final readonly class ProposalDockView
{
    public function __construct(private ProposalDock $dock) {}

    /**
     * @return array<string, mixed>
     */
    public function data(): array
    {
        $proposal = $this->dock->loadStep($this->dock->activeStepId());
        $steps = $this->stepViews();
        $buttons = new ProposalDockButtons($this->dock);
        $this->dock->state->shownOverwrites = $this->dock->overwriteIds();

        return [
            'proposal' => $proposal,
            'steps' => $steps,
            'isPlan' => count($steps) > 1,
            'header' => $buttons->header(),
            'webAccess' => $this->webAccess(),
            'primary' => $buttons->primary(),
            'discard' => $buttons->discard(),
            'waitsToArm' => $buttons->waitsToArm(),
            'approvableRecordCount' => $this->dock->approvableRecordCount(),
            'primaryIsRisky' => $this->dock->primaryIsRisky(),
            'takenBy' => $this->dock->leftOutDependents(),
            'linkedRows' => $this->linkedRowIndexes(),
            'remainingCount' => $proposal instanceof PendingAction ? $this->remainingCountOf($proposal) : 0,
        ];
    }

    /**
     * What the React card draws, or null when nothing waits for a decision.
     *
     * @return array<string, mixed>|null
     */
    public function forClient(): ?array
    {
        $data = $this->data();

        if ($data['proposal'] === null) {
            return null;
        }

        return [
            ...Arr::only($data, ['isPlan', 'header', 'webAccess', 'primary', 'discard', 'waitsToArm']),
            'steps' => array_map(static fn (array $step): array => Arr::except($step, ['fields', 'editableCodes', 'title', 'createLabel', 'items']), $data['steps']),
        ];
    }

    /**
     * Everything the card needs to render one step, so the view stays a template
     * rather than a second place where proposal semantics are decided.
     *
     * @return list<array<string, mixed>>
     */
    public function stepViews(): array
    {
        $pendingIds = array_map(static fn (PendingAction $pending): string => (string) $pending->getKey(), $this->dock->planSteps());
        $steps = array_map(fn (PendingAction $step): array => $this->stepView($step, $pendingIds), $this->dock->shownSteps());
        $leftOut = new ProposalDockLeftOut($this->dock, $steps);

        return array_map(static fn (array $step): array => [...$step, ...$leftOut->of($step['id'])], $steps);
    }

    /**
     * @param  list<string>  $pendingIds
     * @return array<string, mixed>
     */
    private function stepView(PendingAction $step, array $pendingIds): array
    {
        $entity = $step->entity_type;
        $recordType = is_string($step->display_data['record_type'] ?? null) ? $step->display_data['record_type'] : $entity->value;
        $editableCodes = $this->dock->editableCodesOf($step);
        $values = new ProposalDockValues($this->dock->state, $step, $this->refLinksOf($step, $pendingIds), $editableCodes);
        $fields = $this->withOverwrittenValues($step, 0, $this->visibleRows($step, $this->dock->recordFieldsOf($step)));
        $recordLabel = $this->stepRecordLabel($step);
        $summary = $this->dock->stepSummary($step);
        $name = $recordLabel !== '' ? $recordLabel : $summary;
        $isBatch = ProposalPayload::from($step)->isBatch;
        $isPlan = count($this->dock->shownSteps()) > 1;

        return [
            'id' => (string) $step->getKey(),
            'entity_type' => $entity->value,
            'recordType' => $recordType,
            'entityIcon' => RecordChipRenderer::iconPath($recordType) ?? $entity->iconPath(),
            'summary' => $summary,
            'title' => is_string($step->display_data['title'] ?? null) ? $step->display_data['title'] : '',
            'recordLabel' => $recordLabel,
            'name' => $name,
            'verb' => $recordLabel === '' ? null : $this->verbOf($step),
            'fields' => $fields,
            'editableCodes' => $editableCodes,
            'needsOwnApproval' => $step->needsOwnApproval(),
            'isBatch' => $isBatch,
            'entityNoun' => $entity->inlineName(),
            'createLabel' => $entity->createLabel(),
            'deletes' => $entity->deletes($step->operation),
            'warnings' => $this->dock->warningsOf($step),
            'overwrite' => $isBatch ? null : $this->overwriteNoticesOf($step)[0] ?? null,
            'repeat' => $isBatch ? null : $this->repeatNoticesOf($step)[0] ?? null,
            ...$this->batchValueViews($step, $values, $this->batchItemViews($step)),
            'line' => $isPlan && ! $isBatch ? $values->line($this->planRows($step, $fields, $name)) : null,
            'rows' => $isPlan || $isBatch ? [] : $this->singleRows($step, $values, $fields, $recordLabel),
            'ownLine' => $isPlan && $step->needsOwnApproval() ? $this->ownLineOf($step, $values, $fields) : null,
        ];
    }

    private function verbOf(PendingAction $step): string
    {
        return match ($step->operation) {
            PendingActionOperation::Update => __('Update'),
            PendingActionOperation::Delete => __('Delete'),
            PendingActionOperation::Create => $step->entity_type->createLabel(),
        };
    }

    /**
     * @return array{note: string, reason: string|null}|null
     */
    private function webAccess(): ?array
    {
        $steps = $this->dock->shownSteps();

        if (count($steps) !== 1 || $steps[0]->entity_type !== ProposalEntity::WebAccess) {
            return null;
        }

        $reason = $steps[0]->display_data['reason'] ?? null;

        return [
            'note' => __(':name wants to search the web for this.', ['name' => config('chat.assistant_name')]),
            'reason' => is_string($reason) && $reason !== '' ? $reason : null,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $fields
     * @return list<array<string, mixed>>
     */
    private function planRows(PendingAction $step, array $fields, string $name): array
    {
        return $step->operation === PendingActionOperation::Delete
            ? array_values(array_filter($fields, static fn (array $row): bool => ! self::repeatsName($row, $name)))
            : $fields;
    }

    /**
     * @param  list<array<string, mixed>>  $fields
     * @return list<array<string, mixed>>
     */
    private function singleRows(PendingAction $step, ProposalDockValues $values, array $fields, string $recordLabel): array
    {
        $excludable = $this->dock->excludableCodesOf($step);
        $excluded = $this->dock->state->excludedFields;

        return array_values(array_map(static function (array $row) use ($values, $excludable, $excluded): array {
            $code = $row['code'] ?? null;

            return [
                ...$values->row($row),
                'isOpen' => $values->isOpen($row),
                'canLeaveOut' => $code !== null && in_array($code, $excludable, true),
                'isLeftOut' => $code !== null && in_array($code, $excluded, true),
            ];
        }, array_filter($fields, static fn (array $row): bool => ! self::repeatsName($row, $recordLabel))));
    }

    /**
     * A step approved on its own, announced in the list of the plan it waits behind.
     *
     * @param  list<array<string, mixed>>  $fields
     * @return array{verb: string, recipient: string|null, rows: list<array<string, mixed>>}
     */
    private function ownLineOf(PendingAction $step, ProposalDockValues $values, array $fields): array
    {
        $recipient = array_find($fields, static fn (array $row): bool => in_array($row['label'] ?? null, [__('To'), 'To'], true))['value'] ?? null;

        return [
            'verb' => $step->entity_type->followUpLabel(),
            'recipient' => is_string($recipient) && $recipient !== '' ? $recipient : null,
            'rows' => array_map($values->row(...), $fields),
        ];
    }

    /**
     * The earlier steps of the plan this step links to, as the exact text its display rows
     * carry for them. A link to a step still pending is drawn as a "new" chip.
     *
     * @param  list<string>  $pendingIds
     * @return list<array{display: string, name: string, isNew: bool}>
     */
    private function refLinksOf(PendingAction $step, array $pendingIds): array
    {
        $plan = $this->dock->planAllSteps();
        $links = [];

        foreach (PlanReference::targetsIn($step->action_data) as $target) {
            foreach ($plan as $position => $candidate) {
                if ((string) $candidate->getKey() !== PlanReference::actionId($target)) {
                    continue;
                }

                $record = ProposalPayload::from($candidate)->recordAtOrEmpty(PlanReference::index($target) ?? 0);
                $name = $record[$candidate->entity_type->titleKey()] ?? null;

                if (is_string($name) && $name !== '') {
                    $links[] = [
                        'display' => RecordNameResolver::planLabel($name, $position + 1),
                        'name' => $name,
                        'isNew' => in_array((string) $candidate->getKey(), $pendingIds, true),
                    ];
                }
            }
        }

        return $links;
    }

    /**
     * A create lists only what it sets: a value left empty is not a change, so its row stays out.
     * An update keeps "(none)", because there it means a value is being cleared.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function visibleRows(PendingAction $step, array $rows): array
    {
        if ($step->operation !== PendingActionOperation::Create) {
            return $rows;
        }

        return array_values(array_filter($rows, static function (array $row): bool {
            $value = $row['new'] ?? $row['value'] ?? null;

            if (is_array($row['values'] ?? null) && $row['values'] !== []) {
                return true;
            }

            $text = is_scalar($value) ? trim((string) $value) : '';

            return $text !== '' && $text !== '(none)' && $text !== __('(none)');
        }));
    }

    /**
     * The record identity shown in the same compact pill used by read results.
     * Create payloads hold the exact title. Other operations keep the current
     * title in their display summary, outside the fields that are changing.
     */
    private function stepRecordLabel(PendingAction $step): string
    {
        // A batch names every record on its own row below, so its header stays
        // the batch summary ("Create 3 people"). A chip here would show only the
        // first record and read as the whole card.
        if (ProposalPayload::from($step)->isBatch) {
            return '';
        }

        return ProposalLabel::name($step->entity_type, $this->dock->currentRecord($step), $this->dock->currentRecordDisplay($step)) ?? '';
    }

    /**
     * One row per still-undecided record of a batch step. Every record is its
     * own visible row, so nothing can be approved or left out unseen.
     *
     * @return list<array{index: int, summary: string, label: string, fields: list<array<string, mixed>>}>
     */
    private function batchItemViews(PendingAction $step): array
    {
        $payload = ProposalPayload::from($step);

        if (! $payload->isBatch) {
            return [];
        }

        return array_map(function (int $index) use ($payload, $step): array {
            $display = $payload->displayAt($index);
            $summary = $display['summary'] ?? $display['title'] ?? __('Record :position', ['position' => $index + 1]);
            $fields = $display['fields'] ?? [];

            return [
                'index' => $index,
                'summary' => is_string($summary) ? $summary : '',
                'label' => $this->itemLabel($step->entity_type, $payload->recordAtOrEmpty($index), $display),
                'fields' => $this->withOverwrittenValues($step, $index, $this->visibleRows($step, is_array($fields) ? array_values($fields) : [])),
            ];
        }, $this->dock->unresolvedIndices($step));
    }

    /**
     * @param  list<array{index: int, summary: string, label: string, fields: list<array<string, mixed>>}>  $items
     * @return array<string, array{row: array<string, mixed>, changeOnly: bool}>
     */
    private function sharedValuesOf(PendingAction $step, array $items): array
    {
        if (count($items) < 2 || $step->operation === PendingActionOperation::Delete || $step->needsOwnApproval()) {
            return [];
        }

        $shown = array_map(static function (array $item): array {
            $byKey = [];

            foreach ($item['fields'] as $field) {
                $key = self::rowKey($field);

                if ($key !== null) {
                    $byKey[$key] ??= ['row' => $field, 'new' => $field['new'] ?? null, 'whole' => json_encode([$field['old'] ?? null, $field['new'] ?? $field['value'] ?? null, $field['values'] ?? null], JSON_THROW_ON_ERROR)];
                }
            }

            return $byKey;
        }, $items);
        $everyItemShows = static fn (string $key, string $part, mixed $value): bool => array_all($shown, static fn (array $byKey): bool => ($byKey[$key][$part] ?? null) === $value);
        $shared = [];

        foreach ($shown[0] as $key => $candidate) {
            if (isset($candidate['row']['group']) || self::repeatsName($candidate['row'], $items[0]['label'])) {
                continue;
            }

            if ($everyItemShows($key, 'whole', $candidate['whole'])) {
                $shared[$key] = ['row' => $candidate['row'], 'changeOnly' => false];
            } elseif ($step->operation === PendingActionOperation::Update && ! in_array($candidate['new'], [null, ''], true) && $everyItemShows($key, 'new', $candidate['new'])) {
                $shared[$key] = ['row' => array_diff_key($candidate['row'], ['old' => true]), 'changeOnly' => true];
            }
        }

        return $shared;
    }

    /**
     * @param  list<array{index: int, summary: string, label: string, fields: list<array<string, mixed>>}>  $items
     * @return array{items: list<array<string, mixed>>, groups: list<array{title: string, items: list<array<string, mixed>>}>, shared: array<string, mixed>|null}
     */
    private function batchValueViews(PendingAction $step, ProposalDockValues $values, array $items): array
    {
        $shared = $this->sharedValuesOf($step, $items);
        $iconsOf = static fn (array $rows): array => array_values(array_filter(array_column($rows, AttributeIcon::KEY), is_string(...)));
        $rowFields = static fn (array $item): array => array_values(array_map(
            static fn (array $field): array => ($shared[self::rowKey($field) ?? '']['changeOnly'] ?? false) ? array_diff_key($field, ['new' => true, 'values' => true]) : $field,
            array_filter($item['fields'], static fn (array $field): bool => ! isset($field['group'])
                && ($shared[self::rowKey($field) ?? '']['changeOnly'] ?? true)
                && ! self::repeatsName($field, $item['label'])),
        ));

        $sharedRows = array_column($shared, 'row');
        $rowsOf = array_map($rowFields, $items);
        $sharedIcons = array_count_values($iconsOf($sharedRows));
        $overwrites = $this->overwriteNoticesOf($step);
        $repeats = $this->repeatNoticesOf($step);
        $linked = $this->linkedRowIndexes()[(string) $step->getKey()] ?? [];
        $leftOut = $this->dock->leftOutRowMap()[(string) $step->getKey()] ?? [];

        $items = array_map(static fn (array $item, array $rows): array => [
            ...$item,
            'line' => $values->line($rows, $item['index'], $sharedIcons),
            'isLeftOut' => in_array($item['index'], $leftOut, true),
            'linkedFrom' => $linked[$item['index']] ?? null,
            'overwrite' => $overwrites[$item['index']] ?? null,
            'repeat' => $repeats[$item['index']] ?? null,
        ], $items, $rowsOf);

        return [
            'items' => $items,
            'groups' => $this->grouped($items),
            // The header sits above every row, so an icon either shows cannot stand in for a label in the other.
            'shared' => $sharedRows === [] ? null : $values->line($sharedRows, null, array_fill_keys(array_unique($iconsOf(array_merge(...$rowsOf))), 1), isEditable: false),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return list<array{title: string, items: list<array<string, mixed>>}>
     */
    private function grouped(array $items): array
    {
        $groups = [];

        foreach ($items as $item) {
            $title = (string) (array_find($item['fields'], static fn (array $field): bool => isset($field['group']))['group'] ?? '');
            $groups[$title][] = Arr::except($item, ['fields', 'summary']);
        }

        return array_map(static fn (string|int $title, array $items): array => ['title' => (string) $title, 'items' => $items], array_keys($groups), $groups);
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private static function rowKey(array $row): ?string
    {
        // A custom attribute may carry a built-in row's label, so only its code tells the two apart.
        $key = $row['code'] ?? $row['label'] ?? null;

        return is_string($key) && $key !== '' ? $key : null;
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private static function repeatsName(array $row, string $name): bool
    {
        // The line or row header already names the record; an uneditable row saying it again is noise.
        return ! isset($row['code']) && $name !== '' && ($row['value'] ?? null) === $name;
    }

    /**
     * The identity a batch row leads with: the record's own name, from its data or its title row.
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $display
     */
    private function itemLabel(ProposalEntity $entity, array $data, array $display): string
    {
        $name = ProposalLabel::name($entity, $data, $display);

        if ($name !== null) {
            return $name;
        }

        $title = $display['title'] ?? null;

        if (is_string($title) && $title !== '') {
            return $title;
        }

        $summary = $display['summary'] ?? null;

        return is_string($summary) ? $summary : '';
    }

    /**
     * An overwritten row strikes the value it now replaces, not the one the proposal read.
     * A link list has no single value to strike, so it keeps its row.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function withOverwrittenValues(PendingAction $step, int $index, array $rows): array
    {
        $conflicts = $this->dock->overwrites()[(string) $step->getKey()][$index] ?? [];

        if ($conflicts === []) {
            return $rows;
        }

        return array_map(static function (array $row) use ($conflicts): array {
            foreach ($conflicts as $conflict) {
                $matches = isset($row['code'])
                    ? $row['code'] === $conflict->key
                    : ($row['label'] ?? null) === $conflict->field;

                if ($matches && ! str_ends_with($conflict->key, '_ids')) {
                    return [...$row, 'old' => $conflict->value];
                }
            }

            return $row;
        }, $rows);
    }

    /**
     * @return array<int, array{text: string, url: string}>
     */
    private function repeatNoticesOf(PendingAction $step): array
    {
        $repeats = once(fn (): array => resolve(ProposalRepeatsQuery::class)->forSteps($this->dock->user, $this->dock->stepsStillIn()));

        return array_map(
            static fn (array $repeat): array => [
                'text' => __('":name" was created earlier in this conversation. Approving adds another :entity with that name.', [
                    'name' => $repeat['name'],
                    'entity' => $step->entity_type->inlineName(),
                ]),
                'url' => $repeat['url'],
            ],
            $repeats[(string) $step->getKey()] ?? [],
        );
    }

    /**
     * @return array<int, string>
     */
    private function overwriteNoticesOf(PendingAction $step): array
    {
        return array_map(
            fn (array $conflicts): string => ProposalConflictNotice::for($conflicts, $this->dock->user),
            $this->dock->overwrites()[(string) $step->getKey()] ?? [],
        );
    }

    /**
     * Rows that a later step links to, by batch step id and row index, named after the
     * step that links to them. A step that is left out no longer holds a row in.
     *
     * @return array<string, array<int, string>>
     */
    private function linkedRowIndexes(): array
    {
        return array_map(
            fn (array $rows): array => array_map($this->dock->stepSummary(...), $rows),
            $this->dock->linkedRows(),
        );
    }

    private function remainingCountOf(PendingAction $pendingAction): int
    {
        return max(1, count($this->dock->unresolvedIndices($pendingAction)));
    }
}
