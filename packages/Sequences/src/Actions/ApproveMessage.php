<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Actions;

use App\Enums\CreationSource;
use App\Models\Task;
use App\Models\User;
use App\Support\CurrentSource;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Relaticle\Sequences\Data\AutomationHold;
use Relaticle\Sequences\Data\Step;
use Relaticle\Sequences\Exceptions\DeliveryWaiting;
use Relaticle\Sequences\Exceptions\ExecutionRefused;
use Relaticle\Sequences\Execution\Actions\AdvanceRun;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Models\SequenceMessage;

final readonly class ApproveMessage
{
    public function __construct(private LockAddress $address, private DeliverStep $deliver, private AdvanceRun $advance) {}

    // The approval is for the message as it was shown. Anything that changed since is shown again instead of sent.
    public function execute(User $sender, SequenceMessage $message, string $revision): void
    {
        abort_unless(CurrentSource::get() === CreationSource::WEB, 403);
        $workspace = $sender->currentWorkspace;
        $actor = $workspace === null ? null : User::query()->memberOf($workspace)->find($sender->id);
        abort_unless($actor instanceof User && $workspace->id === $message->workspace_id, 403);
        $actor->forceFill(['current_workspace_id' => $workspace->id])->setRelation('currentWorkspace', $workspace);
        abort_unless($actor->can('create', Task::class), 403);
        $address = Enrollment::query()->visibleTo($actor)->where('run_id', $message->run_id)->value('address');

        $refusal = $this->address->execute($workspace->id, $address, fn (): ?string => DB::transaction(function () use ($actor, $message, $revision): ?string {
            $row = Enrollment::query()->visibleTo($actor)->where('run_id', $message->run_id)->lockForUpdate()->firstOrFail();
            abort_unless($row->owner_id === $actor->id, 403);
            $run = $row->run()->lockForUpdate()->firstOrFail();
            $row->setRelation('run', $run);
            $locked = SequenceMessage::query()->lockForUpdate()->findOrFail($message->id);
            $step = Arr::first($row->definition()->steps, static fn (Step $step): bool => $step->id === $locked->step_id);
            if ($locked->state !== SequenceMessage::REVIEW || ! $step instanceof Step || ! $row->awaits($locked->step_id, SequenceMessage::APPROVAL)) {
                return 'stale';
            }

            $now = now();
            $approved = $locked->revision === $revision;
            if ($approved) {
                $locked->update(['approved_by' => $actor->id, 'approved_at' => $now]);
            }
            $run->defer(SequenceMessage::APPROVAL, $now);
            try {
                $this->deliver->execute($actor, $row, $step);
            } catch (DeliveryWaiting $wait) {
                $run->defer($wait->reason, $now->addMinutes(DeliveryWaiting::RECHECK_MINUTES));

                return $approved ? $this->approved($row, $locked, $actor) : 'changed';
            } catch (ExecutionRefused $error) {
                $locked->update(['approved_by' => null, 'approved_at' => null]);
                $this->advance->execute($run, $locked->step_id, AutomationHold::eventKey($error->reason), 'blocked', $now, null);

                return 'held';
            }
            if ($locked->refresh()->state !== SequenceMessage::QUEUED) {
                $locked->update(['approved_by' => null, 'approved_at' => null]);

                return 'changed';
            }

            return $this->approved($row, $locked, $actor);
        }));

        if ($refusal !== null) {
            throw ValidationException::withMessages(['message' => __("sequences::work.approval_$refusal")]);
        }
    }

    // The approval is history as soon as it is given, also when the step has to wait before it is queued.
    private function approved(Enrollment $row, SequenceMessage $message, User $actor): null
    {
        $row->run->events()->create([
            'workspace_id' => $row->workspace_id, 'step_id' => $message->step_id, 'event_key' => "approved:$message->id:".Str::ulid(),
            'actor_id' => $actor->id, 'source' => CurrentSource::get()->value, 'reason' => 'message_approved', 'occurred_at' => now(),
        ]);

        return null;
    }
}
