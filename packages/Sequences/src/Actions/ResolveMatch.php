<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Actions;

use App\Models\User;
use Illuminate\Validation\ValidationException;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Models\SequenceSignal;
use Relaticle\Sequences\Models\SequenceSuppression;

final readonly class ResolveMatch
{
    public function __construct(private ChangeEnrollment $change, private CloseReminder $close, private SuppressAddress $suppress, private LockAddress $address, private CancelRunMail $cancel, private LockAddressRuns $runs) {}

    public function execute(User $user, Enrollment $enrollment, string $signalId, string $requestId): void
    {
        $signal = SequenceSignal::query()->where('workspace_id', $user->currentWorkspace->id)->findOrFail($signalId);
        if ($signal->kind === SequenceSignal::BOUNCE) {
            $this->confirmBounce($user, $enrollment, $signalId, $requestId);

            return;
        }
        $exit = Enrollment::EXITS[$signal->kind] ?? abort(404);
        $this->address->execute($enrollment->workspace_id, $enrollment->address, fn () => $this->change->execute($user, $enrollment, null, $requestId, $exit, function (Enrollment $row, User $actor) use ($signalId, $exit): void {
            abort_unless($row->owner_id === $actor->id, 403);
            if ($row->pendingSignal() !== $signalId) {
                throw ValidationException::withMessages(['stale' => __('sequences::work.stale')]);
            }
            $this->close->execute($actor, $row, false);
            $this->cancel->execute($row->run);
            $row->end($exit);
        }, detail: 'confirmed'));
    }

    // A confirmed bounce suppresses the address and puts the run back where it was. It ends nothing.
    private function confirmBounce(User $user, Enrollment $enrollment, string $signalId, string $requestId): void
    {
        $this->address->execute($enrollment->workspace_id, $enrollment->address, function () use ($user, $enrollment, $signalId, $requestId): void {
            $this->runs->execute($enrollment->workspace_id, array_filter([$enrollment->address]), runs: false);
            $this->change->execute($user, $enrollment, null, $requestId, 'bounced', function (Enrollment $row, User $actor) use ($signalId): void {
                abort_unless($row->owner_id === $actor->id, 403);
                if ($row->pendingSignal() !== $signalId || $row->address === null) {
                    throw ValidationException::withMessages(['stale' => __('sequences::work.stale')]);
                }
                $this->suppress->execute($actor->currentWorkspace, $row->address, SequenceSuppression::BOUNCED, "signal:$signalId", $actor->id);
                $row->run->restore();
            }, detail: 'confirmed');
        });
    }
}
