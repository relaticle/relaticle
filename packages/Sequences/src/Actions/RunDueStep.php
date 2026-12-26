<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Actions;

use App\Contracts\Entitlements;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Relaticle\Sequences\Data\AutomationHold;
use Relaticle\Sequences\Data\StepOutcome;
use Relaticle\Sequences\Exceptions\DeliveryWaiting;
use Relaticle\Sequences\Exceptions\ExecutionRefused;
use Relaticle\Sequences\Exceptions\ReminderBlocked;
use Relaticle\Sequences\Execution\Actions\AdvanceRun;
use Relaticle\Sequences\Execution\Models\Run;
use Relaticle\Sequences\Jobs\WriteStepTexts;
use Relaticle\Sequences\Models\Enrollment;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

final readonly class RunDueStep
{
    public function __construct(
        private ActAsSystem $system,
        private Entitlements $entitlements,
        private PrepareStep $prepare,
        private OpenReminder $open,
        private AdvanceRun $advance,
        private ResolveStep $resolve,
        private DeliverStep $deliver,
        private ApplyRecordStep $apply,
        private LockAddress $address,
        private WakeRun $wake,
    ) {}

    public function execute(string $workspaceId, string $runId, string $stepId): void
    {
        $workspace = Workspace::query()->find($workspaceId);
        if (! $workspace) {
            return;
        }

        $this->system->execute($workspace, function () use ($workspace, $runId, $stepId): void {
            // No path changes the address after enrollment, so this read needs no lock.
            $address = Enrollment::query()->where('run_id', $runId)->value('address');
            $this->address->execute($workspace->id, $address, fn () => DB::transaction(function () use ($workspace, $runId, $stepId): void {
                $row = Enrollment::query()->where('run_id', $runId)->whereNull('ended_at')->lockForUpdate()->first();
                $run = $row?->run()->due()->where('step_id', $stepId)->lockForUpdate()->first();
                if ($row && $run) {
                    $row->setRelation('run', $run);
                    $run->state === 'paused' ? $this->wake->execute($workspace, $row) : $this->attempt($workspace, $row, $run);
                }
            }));
        });
    }

    private function attempt(Workspace $workspace, Enrollment $row, Run $run): void
    {
        try {
            // Roll back the whole reminder without releasing the run lock needed to schedule its retry.
            DB::transaction(function () use ($workspace, $row, $run): void {
                throw_unless($this->entitlements->allowsSequences($workspace->refresh()->loadMissing('subscriptions')), ReminderBlocked::class, 'workspace');

                $steps = $row->remaining($row->definition());
                $owner = User::query()->memberOf($workspace)->find($row->owner_id);
                throw_if(! $owner && $steps[0]->isUnattended(), ExecutionRefused::class, 'owner');
                throw_unless($owner, AuthorizationException::class);
                $owner->forceFill(['current_workspace_id' => $workspace->id])->setRelation('currentWorkspace', $workspace);
                Auth::guard('web')->setUser($owner);
                if ($steps[0]->isUnattended()) {
                    $steps[0]->isRecordStep()
                        ? $this->apply->execute($owner, $row, $steps[0]->id)
                        : $this->deliver->execute($owner, $row, $steps[0]);

                    return;
                }
                $expiry = $row->expiryAt($steps[0], $steps[1] ?? null);
                if ($run->state === 'open' || $expiry?->lessThanOrEqualTo(now())) {
                    $this->resolve->execute($owner, $row, $run->step_id, new StepOutcome('expired'), "expire:$run->step_id");

                    return;
                }

                $prepared = $this->prepare->execute($owner, $row, $steps[0]->id);
                if ($prepared->held()) {
                    $this->advance->execute($run, $run->step_id, $prepared->blockKey(), 'blocked', now(), null);

                    return;
                }

                $this->open->execute($owner, $row, $steps[0], $prepared);
                $this->advance->execute($run, $run->step_id, "open:$run->step_id:".Str::ulid(), 'opened', now(), $expiry);
            });
        } catch (DeliveryWaiting $wait) {
            $run->defer($wait->reason, $wait->recheckAt());
            if ($wait->reason === DeliveryWaiting::AI_TEXT) {
                dispatch(new WriteStepTexts($workspace->id, $row->id, $run->step_id))->afterCommit();
            }
        } catch (ExecutionRefused $error) {
            $this->advance->execute($run, $run->step_id, AutomationHold::eventKey($error->reason), 'blocked', now(), null);
        } catch (AuthorizationException|ValidationException|HttpExceptionInterface|ReminderBlocked $error) {
            $reason = $error instanceof ReminderBlocked ? $error->reason : 'access';
            $this->advance->execute($run, $run->step_id, "blocked:$reason:".Str::ulid(), 'blocked', now(), null);
        } catch (Throwable $error) {
            report($error);
            $this->advance->execute($run, $run->step_id, 'attempt:'.Str::ulid(), 'failed', now(), null);
        }
    }
}
