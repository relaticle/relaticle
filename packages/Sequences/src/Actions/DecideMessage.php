<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Actions;

use App\Enums\CreationSource;
use App\Models\User;
use App\Support\CurrentSource;
use Closure;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Relaticle\Sequences\Data\Step;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Models\SequenceMessage;

final readonly class DecideMessage
{
    public function __construct(private LockAddress $address) {}

    // Only its sender decides about a message that waits for approval, and only in the app.
    /** @param  Closure(Enrollment, SequenceMessage, Step, User): ?string  $decide  returns why the decision did not go through */
    public function execute(User $sender, SequenceMessage $message, Closure $decide): void
    {
        abort_unless(CurrentSource::get() === CreationSource::WEB, 403);
        $workspace = $sender->currentWorkspace;
        $actor = $workspace === null ? null : User::query()->memberOf($workspace)->find($sender->id);
        abort_unless($actor instanceof User && $workspace->id === $message->workspace_id, 403);
        $actor->forceFill(['current_workspace_id' => $workspace->id])->setRelation('currentWorkspace', $workspace);
        $address = Enrollment::query()->visibleTo($actor)->where('run_id', $message->run_id)->value('address');

        $refusal = $this->address->execute($workspace->id, $address, fn (): ?string => DB::transaction(function () use ($actor, $message, $decide): ?string {
            $row = Enrollment::query()->visibleTo($actor)->where('run_id', $message->run_id)->lockForUpdate()->firstOrFail();
            abort_unless($row->decidedBy($actor), 403);
            $row->setRelation('run', $row->run()->lockForUpdate()->firstOrFail());
            $locked = SequenceMessage::query()->lockForUpdate()->findOrFail($message->id);
            $step = Arr::first($row->definition()->steps, static fn (Step $step): bool => $step->id === $locked->step_id);
            if ($locked->state !== SequenceMessage::REVIEW || ! $step instanceof Step || ! $row->awaits($locked->step_id, SequenceMessage::APPROVAL)) {
                return 'stale';
            }

            return $decide($row, $locked, $step, $actor);
        }));

        if ($refusal !== null) {
            throw ValidationException::withMessages(['message' => __("sequences::work.approval_$refusal")]);
        }
    }
}
