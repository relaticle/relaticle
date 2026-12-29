<?php

declare(strict_types=1);

namespace Relaticle\Chat\Services;

use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;
use Relaticle\Chat\Actions\SetWebSearchPreference;
use Relaticle\Chat\Enums\PendingActionStatus;
use Relaticle\Chat\Enums\ProposalEntity;
use Relaticle\Chat\Enums\WebSearchPreference;
use Relaticle\Chat\Models\PendingAction;
use Relaticle\Chat\Queries\ProposalReceiptsQuery;
use Relaticle\Chat\Support\ApprovalFailureMessage;
use Relaticle\Chat\Support\ProposalPayload;
use Relaticle\Chat\Support\ProposalProgress;
use Relaticle\Chat\Support\RecordReferenceResolver;
use RuntimeException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Throwable;

/**
 * What Approve, Discard and the shortcut do on the approval card, and what the chat is told about it.
 */
final readonly class ProposalDockDecisions
{
    public function __construct(
        private ProposalDock $dock,
        private ProposalPlanService $plan,
        private PendingActionService $proposals,
        private ProposalReceiptsQuery $receipts,
        private SetWebSearchPreference $webSearch,
    ) {}

    public function approveFromKeyboard(): void
    {
        if ($this->dock->primaryIsRisky()) {
            return;
        }

        $step = $this->dock->loadStep($this->dock->activeStepId());

        if (count($this->dock->planSteps()) > 1 || ($step instanceof PendingAction && ProposalPayload::from($step)->isBatch && ! $step->needsOwnApproval())) {
            if ($this->dock->approvableRecordCount() > 0) {
                $this->approveAll();
            }

            return;
        }

        if ($step?->entity_type->approvesFromKeyboard() !== true) {
            return;
        }

        if ($step->needsOwnApproval()) {
            $this->approveStep((string) $step->getKey());

            return;
        }

        $this->createCurrent();
    }

    /**
     * Approve every remaining step of the plan, in order, after rejecting what the
     * user left out.
     *
     * Steps commit one at a time and execution stops at the first failure, so the
     * card reports what did happen rather than pretending the plan was atomic.
     */
    public function approveAll(): void
    {
        if ($this->dock->state->editingFieldCode !== null || $this->refusesUnseenOverwrite()) {
            return;
        }

        $anchor = $this->dock->loadStep($this->dock->state->pendingActionId);

        if (! $anchor instanceof PendingAction) {
            $this->reportLapsedStep();

            return;
        }

        $this->dock->ensureTenantContext();

        $leftOutRows = $this->dock->leftOutRowMap();
        $affectedIds = $this->leftOutAffectedIds();

        try {
            $result = $this->plan->approveAll($anchor, $this->dock->user, $this->dock->state->leftOutSteps, $leftOutRows);
        } catch (QueryException $exception) {
            $this->announceLeftOut($affectedIds, $leftOutRows);
            $this->reportDatabaseFailure($anchor, $exception);

            return;
        } catch (TransportExceptionInterface $exception) {
            $this->announceLeftOut($affectedIds, $leftOutRows);
            $this->reportDeliveryFailure($anchor, $exception);

            return;
        } catch (RuntimeException|ValidationException $exception) {
            $this->announceLeftOut($affectedIds, $leftOutRows);
            $this->reportApprovalException($anchor, $exception);

            return;
        }

        $this->dock->state->leftOutSteps = [];
        $this->dock->state->leftOutRows = [];

        $this->announceLeftOut($affectedIds, $leftOutRows);

        $receipts = $result['approved'] === [] ? [] : $this->receiptsFor($anchor);

        foreach ($result['approved'] as $step) {
            $this->announceResolution($step, 'approved', $receipts);
        }

        if ($result['failed'] !== null) {
            $this->reportFailedStep($result['failed']['step'], $result['failed']['message'], $result['failed']['shown']);

            return;
        }

        $this->settleAfterResolution($anchor);
    }

    private function reportFailedStep(PendingAction $failed, string $message, string $shown): void
    {
        $step = $this->failingRowSummary($failed) ?? $this->dock->stepSummary($failed);
        $describe = fn (string $reason): string => __(':step could not be completed: :message', ['step' => $step, 'message' => $reason]);

        $this->reportResolveFailure($failed, $describe($message), $describe($shown));

        $remaining = $this->dock->loadStep($this->dock->state->pendingActionId) ?? $this->nextPendingStepOfPlan();

        if ($remaining instanceof PendingAction) {
            $this->dock->state->pendingActionId = (string) $remaining->getKey();
            $this->dock->focusFirstPendingStep($remaining);
        }
    }

    /**
     * An edit landed after the card last rendered: approving now would overwrite it
     * without the warning, so the card refuses once and shows it.
     */
    private function refusesUnseenOverwrite(): bool
    {
        $this->dock->forgetOverwrites();

        if (array_diff($this->dock->overwriteIds(), $this->dock->state->shownOverwrites) === []) {
            return false;
        }

        $this->dock->memory->errors['resolve'] = __('This record changed while you were reviewing. Check the change, then decide again.');

        return true;
    }

    /**
     * @return list<string>
     */
    private function leftOutAffectedIds(): array
    {
        $planIds = array_map(static fn (PendingAction $step): string => (string) $step->getKey(), $this->dock->planSteps());

        return array_values(array_intersect($planIds, [
            ...$this->dock->state->leftOutSteps,
            ...array_keys($this->dock->leftOutDependents()),
            ...array_keys($this->dock->leftOutRowMap()),
        ]));
    }

    /**
     * Tell the transcript what Approve rejected on the way: the left-out rows, then
     * every step that is now rejected (left out, or taken by one that was).
     *
     * @param  list<string>  $affectedIds
     * @param  array<string, list<int>>  $leftOutRows
     */
    private function announceLeftOut(array $affectedIds, array $leftOutRows): void
    {
        foreach (PendingAction::query()->whereKey($affectedIds)->orderBy('id')->get() as $step) {
            $stepId = (string) $step->getKey();
            $progress = ProposalProgress::for($step);
            $receipts = null;

            foreach ($leftOutRows[$stepId] ?? [] as $index) {
                if ($progress->statusOf($index, '') !== 'rejected') {
                    continue;
                }

                $receipts ??= $this->receipts->forStep($step);

                $this->dock->announce(
                    'proposal:resolved',
                    pendingActionId: $stepId,
                    index: $index,
                    decision: 'rejected',
                    finalized: false,
                    record: null,
                    receipts: $receipts,
                );
            }

            if ($step->status === PendingActionStatus::Rejected) {
                $this->announceResolution($step, 'rejected');
            }
        }
    }

    /**
     * Approve one step of the plan, leaving the rest pending.
     */
    public function approveStep(string $stepId): void
    {
        if ($this->dock->state->editingFieldCode !== null || $this->refusesUnseenOverwrite()) {
            return;
        }

        $step = $this->dock->loadStep($stepId);

        if (! $step instanceof PendingAction) {
            $this->reportLapsedStep($stepId);

            return;
        }

        if (! $step->needsOwnApproval()) {
            return;
        }

        if ($this->plan->unmetDependencies($step, $this->plan->steps($step)) !== []) {
            $this->reportResolveFailure($step, __('Approve the earlier step this one links to first.'));

            return;
        }

        $this->dock->ensureTenantContext();

        try {
            $this->plan->approveStep($step, $this->dock->user);
        } catch (QueryException $exception) {
            $this->reportDatabaseFailure($step, $exception);

            return;
        } catch (TransportExceptionInterface $exception) {
            $this->reportDeliveryFailure($step, $exception);

            return;
        } catch (RuntimeException|ValidationException $exception) {
            $this->reportApprovalException($step, $exception, labelled: true);

            return;
        }

        $this->announceResolution($step, 'approved');
        $this->settleAfterResolution($step);
    }

    public function approveAlways(string $stepId): void
    {
        $step = $this->dock->loadStep($stepId);

        if (! $step instanceof PendingAction || $step->entity_type !== ProposalEntity::WebAccess) {
            return;
        }

        $this->approveStep($stepId);

        if ($step->refresh()->status === PendingActionStatus::Approved) {
            $this->webSearch->execute($this->dock->user, WebSearchPreference::Allow);
        }
    }

    /**
     * Reject one step and cancel whatever depended on it.
     */
    public function rejectStep(string $stepId): void
    {
        if ($this->dock->state->editingFieldCode !== null) {
            return;
        }

        $step = $this->dock->loadStep($stepId);

        if (! $step instanceof PendingAction) {
            $this->reportLapsedStep($stepId);

            return;
        }

        if (! $step->needsOwnApproval()) {
            return;
        }

        try {
            $cancelled = $this->plan->reject($step, $this->dock->user);
        } catch (QueryException $exception) {
            $this->reportDatabaseFailure($step, $exception);

            return;
        } catch (RuntimeException $exception) {
            $this->reportApprovalException($step, $exception);

            return;
        }

        $receipts = $this->receiptsFor($step);

        $this->announceResolution($step, 'rejected', $receipts);

        foreach ($cancelled as $cancelledStep) {
            $this->announceResolution($cancelledStep, 'rejected', $receipts);
        }

        $this->settleAfterResolution($step);
    }

    /**
     * Discard the whole plan: every remaining step, none of them executed.
     */
    public function discardAll(): void
    {
        if ($this->dock->state->editingFieldCode !== null) {
            return;
        }

        $steps = $this->dock->planSteps();

        if ($steps === []) {
            $this->reportLapsedStep();

            return;
        }

        foreach ($steps as $step) {
            $fresh = $this->dock->loadStep((string) $step->getKey());

            if (! $fresh instanceof PendingAction) {
                continue;
            }

            try {
                $this->plan->reject($fresh, $this->dock->user);
            } catch (QueryException $exception) {
                $this->reportDatabaseFailure($fresh, $exception);

                return;
            } catch (RuntimeException $exception) {
                $this->reportApprovalException($fresh, $exception);

                return;
            }

            $this->announceResolution($fresh, 'rejected');
        }

        $this->settleAfterResolution($steps[0]);
    }

    public function createCurrent(): void
    {
        if ($this->dock->state->editingFieldCode !== null || $this->refusesUnseenOverwrite()) {
            return;
        }

        $pendingAction = $this->dock->loadStep($this->dock->activeStepId());

        if (! $pendingAction instanceof PendingAction) {
            $this->reportLapsedStep();

            return;
        }

        $this->dock->ensureTenantContext();

        if (ProposalPayload::from($pendingAction)->isBatch) {
            $this->approveBatch($pendingAction);

            return;
        }

        // The button is off for this, but the shortcut lands here directly.
        if ($this->dock->leavesOutEveryChange($pendingAction)) {
            return;
        }

        try {
            $resolved = $this->proposals->approve($pendingAction, $this->dock->user, $this->dock->state->excludedFields);
        } catch (QueryException $exception) {
            // Must precede the RuntimeException arm. QueryException extends
            // PDOException extends RuntimeException, so it would otherwise be caught
            // there and its getMessage() put the failing SQL, the row's values and
            // the connection host straight onto the card and into the transcript.
            $this->reportDatabaseFailure($pendingAction, $exception);

            return;
        } catch (TransportExceptionInterface $exception) {
            // Same reasoning as the QueryException arm: TransportException extends
            // \RuntimeException, and its message names the mail host and port and,
            // on an auth failure, the SMTP username.
            $this->reportDeliveryFailure($pendingAction, $exception);

            return;
        } catch (RuntimeException|ValidationException $exception) {
            // ValidationException is thrown by the action's tenant guards when a
            // referenced record or assignee stopped being reachable between the
            // proposal and the approval. HttpException (from abort_*() inside an
            // action, e.g. a capability guard) is a RuntimeException too. Uncaught,
            // they would leave the button a permanent no-op.
            $this->reportApprovalException($pendingAction, $exception);

            return;
        }

        $this->announceResolution($resolved, 'approved');

        $this->settleAfterResolution($pendingAction);
    }

    private function approveBatch(PendingAction $batch): void
    {
        if (! $batch->needsOwnApproval()) {
            $this->approveAll();

            return;
        }

        $stepId = (string) $batch->getKey();
        $leftOutRows = $this->dock->leftOutRowMap();

        try {
            $this->plan->rejectRows($batch, $this->dock->user, $leftOutRows[$stepId] ?? []);
        } catch (QueryException $exception) {
            $this->reportDatabaseFailure($batch, $exception);

            return;
        } catch (RuntimeException $exception) {
            $this->reportApprovalException($batch, $exception);

            return;
        }

        $this->dock->state->leftOutRows = [];
        $this->announceLeftOut([$stepId], $leftOutRows);

        if ($batch->refresh()->isPending()) {
            $this->approveStep($stepId);

            return;
        }

        $this->settleAfterResolution($batch);
    }

    public function discardCurrent(): void
    {
        if ($this->dock->state->editingFieldCode !== null) {
            return;
        }

        $pendingAction = $this->dock->loadStep($this->dock->activeStepId());

        if (! $pendingAction instanceof PendingAction) {
            $this->reportLapsedStep();

            return;
        }

        try {
            $this->plan->reject($pendingAction, $this->dock->user);
        } catch (QueryException $exception) {
            $this->reportDatabaseFailure($pendingAction, $exception);

            return;
        } catch (RuntimeException $exception) {
            $this->reportApprovalException($pendingAction, $exception);

            return;
        }

        $this->dock->announce(
            'proposal:resolved',
            pendingActionId: $pendingAction->getKey(),
            index: null,
            decision: 'rejected',
            finalized: true,
            record: null,
            receipts: $this->receiptsFor($pendingAction),
        );

        // Rejecting a step cancels its dependents, so the transcript is told about
        // each of them too, a card that silently vanished would read as a bug.
        foreach ($this->cancelledDependentsOf($pendingAction) as $cancelled) {
            $this->announceResolution($cancelled, 'rejected');
        }

        $this->settleAfterResolution($pendingAction);
    }

    /**
     * Steps this rejection cancelled: pending a moment ago, rejected now, and
     * marked with the step that caused it.
     *
     * @return list<PendingAction>
     */
    private function cancelledDependentsOf(PendingAction $step): array
    {
        $candidates = PendingAction::query()
            ->where('workspace_id', $step->workspace_id)
            ->where('conversation_id', $step->conversation_id)
            ->where('turn_id', $step->turn_id)
            ->whereKeyNot($step->getKey())
            ->where('status', PendingActionStatus::Rejected)
            ->get();

        $cancelled = [];

        foreach ($candidates as $candidate) {
            if (($candidate->result_data['cancelled_by'] ?? null) === (string) $step->getKey()) {
                $cancelled[] = $candidate;
            }
        }

        return $cancelled;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function receiptsFor(PendingAction $step): array
    {
        return $this->receipts->forPlanOf($step);
    }

    /**
     * @param  array<string, array<string, mixed>>|null  $receipts
     */
    private function announceResolution(PendingAction $step, string $decision, ?array $receipts = null): void
    {
        $record = null;

        // Only an approval needs the reload: it is the executed write that stamps
        // the created record onto result_data. A cancelled step arrives here
        // already carrying its outcome, from cancelStep()'s saved model.
        if ($decision === 'approved') {
            $step = $step->refresh();
            $record = $this->recordReferenceFor($step);
        }

        // A step cancelled because the step it depended on was rejected has to say
        // so live, not only after a reload. ConversationMessagesQuery sets this on
        // the way back in; without it here the transcript shows a bare "Rejected"
        // in the very session where the cascade happened, which is the outcome
        // PendingActionService::cancelStep() records it to prevent.
        $cancelledBy = $step->result_data['cancelled_by'] ?? null;

        $this->dock->announce(
            'proposal:resolved',
            pendingActionId: $step->getKey(),
            index: null,
            decision: $decision,
            finalized: true,
            record: $record,
            cancelledBy: is_string($cancelledBy) ? $cancelledBy : null,
            receipts: $receipts ?? $this->receiptsFor($step),
        );
    }

    /**
     * After a step resolves, the dock either moves to the plan's next undecided
     * step or closes when there is none left, and when there is none left, the
     * decision itself becomes the next turn.
     */
    private function settleAfterResolution(PendingAction $resolved): void
    {
        $anchor = $this->dock->loadStep($this->dock->state->pendingActionId);

        if ($anchor instanceof PendingAction) {
            $this->dock->focusFirstPendingStep($anchor);

            return;
        }

        $next = $this->nextPendingStepOfPlan();

        if ($next instanceof PendingAction) {
            $this->dock->state->pendingActionId = (string) $next->getKey();
            $this->dock->focusFirstPendingStep($next);

            return;
        }

        $this->dock->state->pendingActionId = null;
        $this->dock->state->activeStepId = null;

        $this->resumeAssistant($resolved);
    }

    /**
     * Hand the decision back to the assistant so the user never has to type
     * "next" to hear what happened or to get the rest of a chained request.
     * The service owns every gate (nothing else pending, once per turn, one
     * credit); this only supplies the turn that was decided.
     */
    private function resumeAssistant(PendingAction $resolved): void
    {
        $conversationId = $resolved->conversation_id;
        $turnId = $resolved->turn_id;

        if ($conversationId === null || $turnId === null) {
            return;
        }

        $queued = resolve(TurnContinuationService::class)->resume(
            $this->dock->user,
            $conversationId,
            $turnId,
            $this->dock->state->model,
        );

        if ($queued) {
            $this->dock->announce('chat:resuming');
        }
    }

    /**
     * The anchor itself can be the step that just resolved, so the plan is
     * re-entered through any sibling that is still pending.
     */
    private function nextPendingStepOfPlan(): ?PendingAction
    {
        $user = $this->dock->user;

        $resolved = PendingAction::query()
            ->whereKey($this->dock->state->pendingActionId ?? '')
            ->where('workspace_id', $user->currentWorkspace->getKey())
            ->first();

        if (! $resolved instanceof PendingAction || $resolved->turn_id === null) {
            return null;
        }

        return PendingAction::query()
            ->where('workspace_id', $user->currentWorkspace->getKey())
            ->where('user_id', $user->getKey())
            ->where('conversation_id', $resolved->conversation_id)
            ->where('turn_id', $resolved->turn_id)
            ->where('status', PendingActionStatus::Pending)
            ->where('expires_at', '>', now())
            ->orderBy('id')
            ->first();
    }

    /**
     * A database error is never shown verbatim: the driver's message carries the
     * statement, its bindings and the connection details. The operator still needs
     * the real thing, so it goes to the log instead.
     *
     * A unique violation here means something got past the actions' re-validation,
     * in practice a second approval landing in the same instant, so it is reported
     * as a race the user can retry, not as a generic failure.
     */
    private function reportDatabaseFailure(PendingAction $pendingAction, QueryException $exception): void
    {
        report($exception);

        $this->reportResolveFailure($pendingAction, $exception->getCode() === '23505'
            ? __('Someone else just made a conflicting change. Reload the page and try again.')
            : __('This change could not be saved. Please try again.'));
    }

    /**
     * The approval transaction rolls back when the mail send throws, so nothing was
     * written and retrying is safe: say exactly that, and keep the transport's own
     * message (mail host, port, SMTP username) out of the card and the transcript.
     */
    private function reportDeliveryFailure(PendingAction $pendingAction, TransportExceptionInterface $exception): void
    {
        report($exception);

        $this->reportResolveFailure($pendingAction, $this->prefixRecord($this->failingRowSummary($pendingAction), ApprovalFailureMessage::forDelivery()));
    }

    private function prefixRecord(?string $record, string $message): string
    {
        return $record === null ? $message : __(':record: :message', ['record' => $record, 'message' => $message]);
    }

    private function failingRowSummary(PendingAction $step): ?string
    {
        if (! ProposalPayload::from($step)->isBatch || $step->isEmailSend()) {
            return null;
        }

        $fresh = $step->fresh() ?? $step;
        $summary = ProposalPayload::from($fresh)->displayAt($this->dock->firstUnresolvedIndex($fresh))['summary'] ?? null;

        return is_string($summary) && $summary !== '' ? $summary : null;
    }

    // The page expires proposals on its own clock, which can run behind the server's.
    private function reportLapsedStep(?string $stepId = null): void
    {
        $user = $this->dock->user;

        $lapsed = PendingAction::query()
            ->whereKey($stepId ?? $this->dock->activeStepId())
            ->where('workspace_id', $user->currentWorkspace->getKey())
            ->where('user_id', $user->getKey())
            ->first();

        if (! $lapsed instanceof PendingAction || ! $lapsed->isPending() || ! $lapsed->isExpired()) {
            return;
        }

        $this->dock->announce('proposal:lapsed', pendingActionId: $lapsed->getKey());
    }

    private function reportApprovalException(PendingAction $pendingAction, Throwable $exception, bool $labelled = false): void
    {
        $record = $labelled ? $this->failingRowSummary($pendingAction) : null;

        $this->reportResolveFailure(
            $pendingAction,
            $this->prefixRecord($record, ApprovalFailureMessage::for($exception)),
            $this->prefixRecord($record, ApprovalFailureMessage::shown($exception)),
        );
    }

    /**
     * Report a failed resolve on the card itself AND to the transcript. The
     * dispatched event alone is not user-visible, so the message is also
     * the `resolve` error that the card shows. A proposal that cannot be
     * resolved must say so rather than leave the button dead.
     */
    private function reportResolveFailure(PendingAction $pendingAction, string $message, ?string $shown = null): void
    {
        $shown ??= $message;
        $this->dock->memory->errors['resolve'] = $shown;

        // Persisted so the model can explain the failure later: without this
        // the card is the only witness, and a proposal discarded after a failed
        // approval reads to the assistant as a plain user rejection.
        $this->proposals->recordResolveFailure($pendingAction, $message);

        $this->dock->announce(
            'proposal:resolve-failed',
            pendingActionId: $pendingAction->getKey(),
            message: $shown,
        );
    }

    /**
     * @return array{id: string, type: string, url: string, label: string|null}|null
     */
    private function recordReferenceFor(PendingAction $pendingAction): ?array
    {
        $resultData = $pendingAction->result_data;
        $recordId = is_array($resultData) ? ($resultData['id'] ?? null) : null;

        if (! is_string($recordId) && ! is_int($recordId)) {
            return null;
        }

        return resolve(RecordReferenceResolver::class)->resolve($pendingAction->entity_type->value, (string) $recordId);
    }
}
