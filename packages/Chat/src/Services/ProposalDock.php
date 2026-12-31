<?php

declare(strict_types=1);

namespace Relaticle\Chat\Services;

use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Relations\Relation;
use Relaticle\Chat\Data\ProposalConflict;
use Relaticle\Chat\Data\ProposalDockMemory;
use Relaticle\Chat\Data\ProposalDockState;
use Relaticle\Chat\Enums\PendingActionOperation;
use Relaticle\Chat\Enums\PendingActionStatus;
use Relaticle\Chat\Models\PendingAction;
use Relaticle\Chat\Queries\ProposalConflictsQuery;
use Relaticle\Chat\Services\Tools\ProposalDisplayBuilder;
use Relaticle\Chat\Services\Tools\ProposalFieldSchemaDescriber;
use Relaticle\Chat\Support\ProposalPayload;
use Relaticle\Chat\Support\ProposalProgress;
use RuntimeException;

/**
 * The card where a member decides what the assistant proposed: the steps of a turn that are still open, and what the
 * member left out of them or has open for editing. ProposalDockView says how it looks and ProposalDockDecisions
 * carries out the decision. The Livewire card and the React card both stand on it.
 */
final readonly class ProposalDock
{
    public function __construct(
        public User $user,
        public ProposalDockState $state,
        public ProposalDockMemory $memory = new ProposalDockMemory,
    ) {}

    public function announce(string $name, mixed ...$detail): void
    {
        $this->memory->events[] = ['name' => $name, 'detail' => $detail];
    }

    public function show(?string $id, ?string $model = null): void
    {
        $this->state->model = $model;
        $this->state->editingFieldCode = null;
        $this->state->editingStepId = null;
        $this->state->excludedFields = [];
        $this->state->leftOutSteps = [];
        $this->state->leftOutRows = [];

        $step = $this->loadStep($id);

        $this->state->pendingActionId = $step?->getKey();
        $this->state->activeStepId = null;

        if ($step instanceof PendingAction) {
            $this->focusFirstPendingStep($step);
        }
    }

    public function openField(string $code, ?string $stepId = null, ?int $index = null): bool
    {
        if ($index !== null && $stepId !== null) {
            $this->focusItem($stepId, $index);
        }

        $step = $this->loadStep($stepId ?? $this->activeStepId());

        if (! $step instanceof PendingAction || ! in_array($code, $this->editableCodesOf($step), true)) {
            return false;
        }

        $this->state->editingStepId = (string) $step->getKey();
        $this->state->editingFieldCode = $code;

        return true;
    }

    public function editedStep(): ?PendingAction
    {
        return $this->loadStep($this->state->editingStepId ?? $this->activeStepId());
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public function saveField(array $input): void
    {
        $step = $this->editedStep();

        if (! $step instanceof PendingAction || ! in_array($this->state->editingFieldCode, $this->editableCodesOf($step), true)) {
            return;
        }

        $index = ProposalPayload::from($step)->isBatch ? $this->cursorFor($step) : null;

        // The cursor comes from the browser, and a record that was already created must keep its values.
        if ($index !== null && ! in_array($index, $this->unresolvedIndices($step), true)) {
            return;
        }

        try {
            resolve(ProposalEditor::class)->applyEdit($step, $this->user, $input, $index);
        } catch (RuntimeException) {
            $this->memory->errors['field'] = __('This change could not be saved. Please review the value and try again.');

            return;
        }

        $this->closeField();
    }

    public function closeField(): void
    {
        $this->state->editingFieldCode = null;
        $this->state->editingStepId = null;
    }

    public function forgetOverwrites(): void
    {
        $this->memory->overwrites = null;
    }

    /**
     * Point the editor at one record of a batch step. Decided items are dropped
     * from the dock queue entirely, so a just-resolved record snaps to the first
     * undecided one instead of re-opening an outcome that lives in the transcript.
     */
    public function focusItem(string $stepId, int $index): void
    {
        $this->state->editingFieldCode = null;
        $this->state->editingStepId = null;
        $this->state->excludedFields = [];

        $pendingAction = $this->loadStep($stepId);

        if (! $pendingAction instanceof PendingAction) {
            return;
        }

        // Focusing a row of a step the dock was not anchored on focuses that
        // step too, so the expanded fields always describe the clicked record.
        $this->state->activeStepId = (string) $pendingAction->getKey();

        $this->state->cursor = in_array($index, $this->unresolvedIndices($pendingAction), true)
            ? $index
            : $this->firstUnresolvedIndex($pendingAction);
    }

    /**
     * The cursor belongs to the active step. Any other step of the plan renders at
     * its own first undecided record, so a card never expands a record the user
     * cannot decide.
     *
     * Only a multi-record step has a cursor at all. A single-record proposal always
     * renders its one record, whatever the client-writable $cursor holds: a plan
     * whose earlier batch step left the cursor past zero must not blank the next
     * step's fields.
     */
    private function cursorFor(PendingAction $pendingAction): int
    {
        if (! ProposalPayload::from($pendingAction)->isBatch) {
            return 0;
        }

        return (string) $pendingAction->getKey() === $this->activeStepId()
            ? $this->state->cursor
            : $this->firstUnresolvedIndex($pendingAction);
    }

    public function activeStepId(): ?string
    {
        return $this->dockedOwnApprovalStep()?->getKey() ?? $this->state->activeStepId ?? $this->state->pendingActionId;
    }

    /**
     * When nothing but own-approval steps is left, the dock shows the first one as its
     * own card and the rest wait their turn.
     */
    public function dockedOwnApprovalStep(): ?PendingAction
    {
        $steps = $this->planSteps();

        if (count($steps) < 2) {
            return null;
        }

        foreach ($steps as $step) {
            if (! $step->needsOwnApproval()) {
                return null;
            }
        }

        return $steps[0];
    }

    /**
     * The steps on the card: the whole plan, or the one step that is decided on its own.
     *
     * @return list<PendingAction>
     */
    public function shownSteps(): array
    {
        $docked = $this->dockedOwnApprovalStep();

        return $docked instanceof PendingAction ? [$docked] : $this->planSteps();
    }

    /**
     * Every change of an update is unchecked, so approving it would write nothing and still say Approved.
     */
    public function leavesOutEveryChange(PendingAction $step): bool
    {
        $codes = $this->excludableCodesOf($step);

        return $step->operation === PendingActionOperation::Update && $codes !== [] && array_diff($codes, $this->state->excludedFields) === [];
    }

    public function loadStep(?string $id): ?PendingAction
    {
        if ($id === null || $id === '') {
            return null;
        }

        $user = $this->user;

        return PendingAction::query()
            ->whereKey($id)
            ->where('workspace_id', $user->currentWorkspace->getKey())
            ->where('user_id', $user->getKey())
            ->where('status', PendingActionStatus::Pending)
            ->where('expires_at', '>', now())
            ->first();
    }

    /**
     * Every step of the plan, decided or not, in order. Approved steps have to
     * stay visible here: a dependency that is approved is not a missing one.
     *
     * @return list<PendingAction>
     */
    public function planAllSteps(): array
    {
        if ($this->memory->steps !== null) {
            return $this->memory->steps;
        }

        $anchor = $this->loadStep($this->state->pendingActionId);

        if (! $anchor instanceof PendingAction) {
            return $this->memory->steps = [];
        }

        return $this->memory->steps = resolve(ProposalPlanService::class)->steps($anchor);
    }

    /**
     * The plan's steps that still need a decision, in order. The dock only ever
     * presents undecided work: a step resolved a moment ago lives in the
     * transcript audit card above.
     *
     * @return list<PendingAction>
     */
    public function planSteps(): array
    {
        return resolve(ProposalPlanService::class)->pendingAmong($this->planAllSteps());
    }

    /**
     * @return array<string, mixed>
     */
    public function currentRecord(PendingAction $pendingAction): array
    {
        return ProposalPayload::from($pendingAction)->recordAtOrEmpty($this->cursorFor($pendingAction));
    }

    public function valueOf(PendingAction $step, string $code): mixed
    {
        $record = $this->currentRecord($step);

        return $step->entity_type->isCore($code)
            ? $record[$code] ?? null
            : (is_array($record['custom_attributes'] ?? null) ? $record['custom_attributes'][$code] ?? null : null);
    }

    /**
     * @return array<string, mixed>
     */
    public function currentRecordDisplay(PendingAction $pendingAction): array
    {
        return ProposalPayload::from($pendingAction)->displayAt($this->cursorFor($pendingAction));
    }

    /**
     * The stored display fields for the current record, used to carry forward
     * read-only relationship rows when rebuilding via ProposalDisplayBuilder.
     *
     * @return list<array<string, mixed>>
     */
    private function currentDisplayFields(PendingAction $pendingAction): array
    {
        $display = $this->currentRecordDisplay($pendingAction);

        return is_array($display['fields'] ?? null) ? array_values($display['fields']) : [];
    }

    /**
     * The current record's display rows, rebuilt through ProposalDisplayBuilder
     * from the record's clean action_data so each owned/editable row carries a
     * `code`. Carried-forward relationship rows stay code-less (read-only). The
     * rebuild is byte-for-byte the stored display because applyEdit re-renders
     * with the same builder. See ProposalCardEditingTest's no-divergence test.
     *
     * @return list<array<string, mixed>>
     */
    public function recordFieldsOf(?PendingAction $pendingAction): array
    {
        if (! $pendingAction instanceof PendingAction) {
            return [];
        }

        $this->ensureTenantContext();

        $existingFields = $this->currentDisplayFields($pendingAction);

        // Only a Create proposal is rebuilt, to attach editable codes. Update and delete rows hold
        // diffs, and an email is never edited, so their stored rows stand.
        if ($pendingAction->operation !== PendingActionOperation::Create || $pendingAction->entity_type->isIndivisible()) {
            return $existingFields;
        }

        $record = $this->currentRecord($pendingAction);

        return resolve(ProposalDisplayBuilder::class)
            ->build($this->user, $pendingAction->entity_type, $record, $existingFields)['fields'];
    }

    /**
     * The set of field codes the dock allows inline editing for the current
     * entity: core keys plus the active, non-deferred custom attribute codes. Derived
     * from ProposalFieldSchemaDescriber so the deferred-field exclusion (FILE_UPLOAD,
     * RECORD/lookup, unsupported kinds) stays single-sourced with the editor.
     *
     * @return list<string>
     */
    public function editableCodesOf(?PendingAction $pendingAction): array
    {
        if (! $pendingAction instanceof PendingAction) {
            return [];
        }

        // Only Create proposals are editable. Never offer edit pencils on delete/update.
        if ($pendingAction->operation !== PendingActionOperation::Create) {
            return [];
        }

        $entity = $pendingAction->entity_type;
        $entityType = $entity->value;

        if ($entity->isIndivisible() || ! is_string(Relation::getMorphedModel($entityType))) {
            return [];
        }

        // Which codes are editable is a property of the entity, not of the record:
        // the describer lists the entity's core keys plus its active, non-deferred
        // custom attributes, and defers by field type rather than by value. stepViews()
        // asks once per step, so without this memo a plan whose steps share an
        // entity type (the usual shape: one company, then its four contacts) re-ran
        // the same CustomAttribute query for every step on every dock round trip.
        if (array_key_exists($entityType, $this->memory->editableCodes)) {
            return $this->memory->editableCodes[$entityType];
        }

        $this->ensureTenantContext();

        $schema = resolve(ProposalFieldSchemaDescriber::class)
            ->describe($this->user, $entity, $this->currentRecord($pendingAction));

        return $this->memory->editableCodes[$entityType] = array_map(
            static fn (array $field): string => (string) $field['code'],
            $schema,
        );
    }

    /**
     * Field codes the user may uncheck: coded rows minus the entity's title key
     * (a create without it fails validation), and for an update only the rows
     * that actually change something. A delete writes no fields at all, and a
     * batch leaves out whole rows instead.
     *
     * @return list<string>
     */
    public function excludableCodesOf(?PendingAction $pendingAction): array
    {
        if (! $pendingAction instanceof PendingAction) {
            return [];
        }

        if ($pendingAction->operation === PendingActionOperation::Delete || $pendingAction->entity_type->isIndivisible() || ProposalPayload::from($pendingAction)->isBatch) {
            return [];
        }

        $titleKey = $pendingAction->entity_type->titleKey();
        $codes = [];

        foreach ($this->recordFieldsOf($pendingAction) as $row) {
            $code = $row['code'] ?? null;

            if (! is_string($code) || $code === '' || $code === $titleKey) {
                continue;
            }

            if ($pendingAction->operation === PendingActionOperation::Update && ! array_key_exists('new', $row)) {
                continue;
            }

            $codes[] = $code;
        }

        return array_values(array_unique($codes));
    }

    public function firstUnresolvedIndex(PendingAction $pendingAction): int
    {
        return ProposalProgress::for($pendingAction)->firstUnresolvedIndex();
    }

    /**
     * Record indices not yet resolved, the only items the dock presents. A decided
     * item leaves this list, so focus can never land back on it.
     *
     * @return list<int>
     */
    public function unresolvedIndices(PendingAction $pendingAction): array
    {
        return ProposalProgress::for($pendingAction)->unresolvedIndices();
    }

    /**
     * Re-anchor the card on the plan's first step still awaiting a decision.
     */
    public function focusFirstPendingStep(PendingAction $anchor): void
    {
        $steps = resolve(ProposalPlanService::class)->pendingSteps($anchor);
        $first = $steps[0] ?? $anchor;

        $this->state->activeStepId = (string) $first->getKey();
        $this->state->cursor = $this->firstUnresolvedIndex($first);
        $this->state->excludedFields = [];
    }

    /**
     * Toggle one attribute checkbox of the active record. Unchecked codes are
     * dropped from the write at approval; the service re-guards the list, so a
     * forged code can at worst be ignored.
     */
    public function toggleField(string $code): void
    {
        $step = $this->loadStep($this->activeStepId());

        if (! $step instanceof PendingAction) {
            return;
        }

        if (! in_array($code, $this->excludableCodesOf($step), true)) {
            return;
        }

        $this->state->excludedFields = in_array($code, $this->state->excludedFields, true)
            ? array_values(array_diff($this->state->excludedFields, [$code]))
            : [...$this->state->excludedFields, $code];
    }

    /**
     * Leave one step out of the approval, or keep it again. A step that links to it
     * goes with it, which leftOutDependents() reports.
     */
    public function toggleLeftOut(string $stepId): void
    {
        $step = $this->planStepById($stepId);

        if (! $step instanceof PendingAction) {
            return;
        }

        $leftOut = $this->state->leftOutSteps;
        $rows = $this->leftOutRowMap();

        unset($rows[$stepId]);

        $this->state->leftOutRows = $rows;
        $this->state->leftOutSteps = in_array($stepId, $leftOut, true)
            ? array_values(array_diff($leftOut, [$stepId]))
            : [...$leftOut, $stepId];
        $this->state->leftOutRows = $this->leftOutRowMap();
    }

    /**
     * Keep several left-out steps again, as one decision.
     *
     * @param  list<string>  $stepIds
     */
    public function keepLeftOut(array $stepIds): void
    {
        $this->state->leftOutSteps = array_values(array_diff($this->state->leftOutSteps, array_filter($stepIds, is_string(...))));
        $this->state->leftOutRows = $this->leftOutRowMap();
    }

    /**
     * Leave one row of a batch step out of the approval, or keep it again. A row that a
     * later step links to, and any row of a step with its own button inside a plan,
     * stays in.
     */
    public function toggleLeftOutRow(string $stepId, int $index): void
    {
        $step = $this->planStepById($stepId);

        if (! $step instanceof PendingAction || ! ProposalPayload::from($step)->isBatch) {
            return;
        }

        if ($step->needsOwnApproval() && count($this->planSteps()) > 1) {
            return;
        }

        if (in_array($stepId, $this->state->leftOutSteps, true) || ! in_array($index, $this->unresolvedIndices($step), true)) {
            return;
        }

        if (isset($this->linkedRows()[$stepId][$index])) {
            return;
        }

        $map = $this->leftOutRowMap();
        $rows = $map[$stepId] ?? [];

        $map[$stepId] = in_array($index, $rows, true)
            ? array_values(array_diff($rows, [$index]))
            : [...$rows, $index];

        $this->state->leftOutRows = $map;
    }

    /**
     * Each step that goes down with a left-out step, mapped to the nearest left-out steps
     * it links through.
     *
     * @return array<string, list<string>>
     */
    public function leftOutDependents(): array
    {
        return resolve(ProposalPlanService::class)->dependentsOfLeftOut($this->planAllSteps(), $this->state->leftOutSteps);
    }

    /**
     * @return array<string, array<int, PendingAction>>
     */
    public function linkedRows(): array
    {
        $leftOut = [...$this->state->leftOutSteps, ...array_keys($this->leftOutDependents())];

        return resolve(ProposalPlanService::class)->linkedRows($this->planAllSteps(), $leftOut);
    }

    /**
     * @return array<string, list<int>>
     */
    public function leftOutRowMap(): array
    {
        $linked = $this->linkedRows();
        $map = [];

        foreach ($this->state->leftOutRows as $stepId => $indexes) {
            $map[$stepId] = array_values(array_filter($indexes, fn (int $index): bool => ! isset($linked[$stepId][$index])));
        }

        return $map;
    }

    private function planStepById(string $stepId): ?PendingAction
    {
        foreach ($this->planSteps() as $step) {
            if ((string) $step->getKey() === $stepId) {
                return $step;
            }
        }

        return null;
    }

    /**
     * Pending steps neither left out nor taken by a left-out step.
     *
     * @return list<PendingAction>
     */
    public function stepsStillIn(): array
    {
        $taken = $this->leftOutDependents();
        $leftOut = $this->state->leftOutSteps;

        return array_values(array_filter(
            $this->planSteps(),
            fn (PendingAction $step): bool => ! in_array((string) $step->getKey(), $leftOut, true)
                && ! isset($taken[(string) $step->getKey()]),
        ));
    }

    /**
     * Records that Approve will write: steps and rows still in, counted per record.
     * A step with its own button is never part of it.
     */
    public function approvableRecordCount(): int
    {
        $count = 0;
        $leftOutRows = $this->leftOutRowMap();

        foreach ($this->stepsStillIn() as $step) {
            if ($step->needsOwnApproval()) {
                continue;
            }

            $stepId = (string) $step->getKey();

            $count += ProposalPayload::from($step)->isBatch
                ? count(array_diff($this->unresolvedIndices($step), $leftOutRows[$stepId] ?? []))
                : 1;
        }

        return $count;
    }

    /**
     * Whether the primary must lose its shortcut: it would run a delete, overwrite an edit
     * made after the proposal, or the one thing left in is approved on its own.
     */
    public function primaryIsRisky(): bool
    {
        $docked = $this->dockedOwnApprovalStep();

        if ($docked instanceof PendingAction) {
            return ! $docked->entity_type->approvesFromKeyboard();
        }

        if ($this->overwrites() !== []) {
            return true;
        }

        $stillIn = $this->stepsStillIn();

        foreach ($stillIn as $step) {
            if ($step->entity_type->deletes($step->operation) || $this->warningsOf($step) !== []) {
                return true;
            }
        }

        return count($stillIn) === 1 && $stillIn[0]->needsOwnApproval() && ! $stillIn[0]->entity_type->approvesFromKeyboard();
    }

    /**
     * @return list<string>
     */
    public function warningsOf(PendingAction $step): array
    {
        $payload = ProposalPayload::from($step);
        $leftOut = $this->leftOutRowMap()[(string) $step->getKey()] ?? [];

        $displays = $payload->isBatch
            ? array_map($payload->displayAt(...), array_diff($this->unresolvedIndices($step), $leftOut))
            : [$step->display_data];

        return array_values(array_filter(
            array_map(static fn (array $display): mixed => $display['warning'] ?? null, $displays),
            static fn (mixed $warning): bool => is_string($warning) && $warning !== '',
        ));
    }

    /**
     * Edits made after the proposal to a field Approve would write. A step, row or field
     * the user left out writes nothing, so it overwrites nothing.
     *
     * @return array<string, array<int, non-empty-list<ProposalConflict>>>
     */
    public function overwrites(): array
    {
        if ($this->memory->overwrites !== null) {
            return $this->memory->overwrites;
        }

        $found = resolve(ProposalConflictsQuery::class)->forSteps($this->user, $this->stepsStillIn());
        $leftOutRows = $this->leftOutRowMap();
        $excludedFields = count($this->planSteps()) > 1 ? [] : $this->state->excludedFields;
        $overwrites = [];

        foreach ($found as $stepId => $byIndex) {
            foreach ($byIndex as $index => $conflicts) {
                $written = array_values(array_filter(
                    $conflicts,
                    static fn (ProposalConflict $conflict): bool => ! in_array($conflict->key, $excludedFields, true),
                ));

                if ($written !== [] && ! in_array($index, $leftOutRows[$stepId] ?? [], true)) {
                    $overwrites[$stepId][$index] = $written;
                }
            }
        }

        return $this->memory->overwrites = $overwrites;
    }

    /**
     * @return list<string>
     */
    public function overwriteIds(): array
    {
        $ids = [];

        foreach ($this->overwrites() as $byIndex) {
            foreach ($byIndex as $conflicts) {
                array_push($ids, ...array_map(static fn (ProposalConflict $conflict): string => $conflict->activityId, $conflicts));
            }
        }

        return array_values(array_unique($ids));
    }

    public function stepSummary(PendingAction $step): string
    {
        // A batch step lists every record as its own row, so its header carries
        // the batch-level summary ("Create 3 people"), not one record's.
        $display = ProposalPayload::from($step)->isBatch
            ? $step->display_data
            : $this->currentRecordDisplay($step);

        $summary = $display['summary']
            ?? $step->display_data['summary']
            ?? $step->display_data['title']
            ?? '';

        return is_string($summary) ? $summary : '';
    }

    public function ensureTenantContext(): void
    {
        if (Filament::getTenant() !== null) {
            return;
        }

        $workspace = $this->user->currentWorkspace;

        if ($workspace === null) {
            return;
        }

        Filament::setTenant($workspace, isQuiet: true);
    }
}
