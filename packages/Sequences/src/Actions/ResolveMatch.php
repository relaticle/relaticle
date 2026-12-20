<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Actions;

use App\Models\User;
use Illuminate\Validation\ValidationException;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Models\SequenceSignal;

final readonly class ResolveMatch
{
    public function __construct(private ChangeEnrollment $change, private CloseReminder $close) {}

    public function execute(User $user, Enrollment $enrollment, string $signalId, string $requestId): void
    {
        $signal = SequenceSignal::query()->where('workspace_id', $user->currentWorkspace->id)->findOrFail($signalId);
        $exit = Enrollment::EXITS[$signal->kind];
        $this->change->execute($user, $enrollment, null, $requestId, $exit, function (Enrollment $row, User $actor) use ($signalId, $exit): void {
            abort_unless($row->owner_id === $actor->id, 403);
            if ($row->pendingSignal() !== $signalId) {
                throw ValidationException::withMessages(['stale' => __('sequences::work.stale')]);
            }
            $this->close->execute($actor, $row, false);
            $row->end($exit);
        }, detail: 'confirmed');
    }
}
