<?php

declare(strict_types=1);

namespace Relaticle\Chat\Services;

use Relaticle\Chat\Models\PendingAction;
use Relaticle\Chat\Support\ProposalPayload;

/**
 * What the approval card counts and what its two buttons say and do. The footer never decides more than the card shows.
 */
final readonly class ProposalDockButtons
{
    /** @var list<PendingAction> */
    private array $steps;

    private bool $isPlan;

    public function __construct(private ProposalDock $dock)
    {
        $this->steps = $dock->shownSteps();
        $this->isPlan = count($this->steps) > 1;
    }

    /**
     * @return array{text: string, ownApprovals: int}|null
     */
    public function header(): ?array
    {
        if (! $this->isPlan) {
            return null;
        }

        $approvable = array_filter($this->steps, static fn (PendingAction $step): bool => ! $step->needsOwnApproval());
        $total = array_sum(array_map(fn (PendingAction $step): int => $this->isBatch($step) ? count($this->dock->unresolvedIndices($step)) : 1, $approvable));
        $count = $this->dock->approvableRecordCount();

        return [
            'text' => $count === $total
                ? trans_choice(':count change|:count changes', $total, ['count' => $total])
                : __(':count of :total changes', ['count' => $count, 'total' => $total]),
            'ownApprovals' => count($this->steps) - count($approvable),
        ];
    }

    /**
     * @return array{label: string, action: string, isDestructive: bool, isBlocked: bool, hint: string|null, hasShortcut: bool}|null
     */
    public function primary(): ?array
    {
        $step = $this->steps[0] ?? null;

        if (! $step instanceof PendingAction || ! $this->hasSomethingToApprove($step)) {
            return null;
        }

        $isBlocked = $this->isEditing() || (! $this->isPlan && $this->dock->leavesOutEveryChange($step));

        return [
            'label' => $this->isPlan ? $this->planLabel() : $this->stepLabel($step),
            'action' => $this->isPlan || $this->approvesRows($step) ? 'approveAll' : 'createCurrent',
            'isDestructive' => $this->deletes($step),
            'isBlocked' => $isBlocked,
            'hint' => $isBlocked ? $this->blockedHint() : null,
            'hasShortcut' => ! $this->dock->primaryIsRisky(),
        ];
    }

    /**
     * @return array{label: string, action: string, isBlocked: bool, hint: string|null}
     */
    public function discard(): array
    {
        $isBlocked = $this->isEditing();

        return [
            'label' => $this->discardLabel(),
            'action' => $this->isPlan ? 'discardAll' : 'discardCurrent',
            'isBlocked' => $isBlocked,
            'hint' => $isBlocked ? $this->blockedHint() : null,
        ];
    }

    /**
     * A write that leaves the workspace holds its buttons for a moment, so a second click on the card before it
     * never decides this one.
     */
    public function waitsToArm(): bool
    {
        return ! $this->isPlan && ($this->steps[0] ?? null)?->needsOwnApproval() === true;
    }

    private function isEditing(): bool
    {
        return $this->dock->state->editingFieldCode !== null;
    }

    private function blockedHint(): string
    {
        return $this->isEditing() ? __('Finish editing the field first') : __('Every change is left out; there is nothing to approve');
    }

    private function discardLabel(): string
    {
        $step = $this->steps[0] ?? null;

        if ($this->isPlan || ($step instanceof PendingAction && $this->approvesRows($step) && ! $this->deletes($step))) {
            return __('Discard all');
        }

        return $step?->entity_type->declineLabel() ?? __('Discard');
    }

    private function hasSomethingToApprove(PendingAction $step): bool
    {
        if ($this->isPlan || ! $step->needsOwnApproval()) {
            return $this->dock->approvableRecordCount() > 0 || (! $this->isPlan && ! $this->isBatch($step));
        }

        return ! $this->isBatch($step) || $this->rowsStillIn($step) > 0;
    }

    private function planLabel(): string
    {
        $stillIn = $this->approvableStillIn();
        $lone = count($stillIn) === 1 ? $stillIn[0] : null;
        $hasOwnApproval = array_any($this->steps, static fn (PendingAction $step): bool => $step->needsOwnApproval());

        return $hasOwnApproval && $lone instanceof PendingAction && ! $this->isBatch($lone)
            ? __('Approve :entity', ['entity' => $lone->entity_type->inlineName()])
            : $this->countLabel();
    }

    private function stepLabel(PendingAction $step): string
    {
        return match (true) {
            $this->approvesRows($step) && ! $this->deletes($step) => $this->countLabel(),
            $this->dock->overwriteIds() !== [] => __('Overwrite'),
            default => $step->entity_type->confirmLabel($step->operation, max(1, $step->needsOwnApproval() ? $this->rowsStillIn($step) : $this->dock->approvableRecordCount())),
        };
    }

    private function countLabel(): string
    {
        $count = $this->dock->approvableRecordCount();

        return trans_choice('Approve :count change|Approve :count changes', $count, ['count' => $count]);
    }

    private function deletes(PendingAction $first): bool
    {
        return array_any(
            $this->isPlan ? $this->approvableStillIn() : [$first],
            static fn (PendingAction $step): bool => $step->entity_type->deletes($step->operation),
        );
    }

    private function approvesRows(PendingAction $step): bool
    {
        return $this->isBatch($step) && ! $step->needsOwnApproval();
    }

    private function rowsStillIn(PendingAction $step): int
    {
        return $this->isBatch($step)
            ? count(array_diff($this->dock->unresolvedIndices($step), $this->dock->leftOutRowMap()[(string) $step->getKey()] ?? []))
            : 0;
    }

    /**
     * @return list<PendingAction>
     */
    private function approvableStillIn(): array
    {
        return array_values(array_filter($this->dock->stepsStillIn(), static fn (PendingAction $step): bool => ! $step->needsOwnApproval()));
    }

    private function isBatch(PendingAction $step): bool
    {
        return ProposalPayload::from($step)->isBatch;
    }
}
