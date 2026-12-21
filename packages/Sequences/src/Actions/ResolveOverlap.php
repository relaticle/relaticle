<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Actions;

use App\Models\Task;
use App\Models\User;
use App\Support\CurrentSource;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use Relaticle\Sequences\Execution\Actions\ResolveReview;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Models\SequenceVersion;
use Relaticle\Sequences\Queries\EnrollmentPreviewQuery;

final readonly class ResolveOverlap
{
    public function __construct(
        private LockEnrollment $lock,
        private EnrollmentPreviewQuery $previews,
        private ResolveReview $resolve,
    ) {}

    public function execute(User $user, Enrollment $enrollment, bool $approve): void
    {
        $row = Enrollment::query()->visibleTo($user)->findOrFail($enrollment->id);
        $version = SequenceVersion::query()->where('sequence_id', $row->sequence_id)->findOrFail($row->run->version_id);
        $this->lock->execute($version, $row->input(), function () use ($user, $row, $version, $approve): void {
            $actor = User::query()->inWorkspace($row->workspace_id)->find($user->id);
            $actor?->setRelation('currentWorkspace', $user->currentWorkspace);
            abort_unless($actor && $actor->can('create', Task::class), 403);
            $current = Enrollment::query()->visibleTo($actor)->lockForUpdate()->findOrFail($row->id);
            abort_unless($current->owner_id === $actor->id, 403);
            $run = $current->run()->lockForUpdate()->firstOrFail();
            if ($run->state !== 'pending' || $current->ended_at) {
                return;
            }
            $dates = [];
            if ($approve) {
                $preview = $this->previews->preview($actor, $version, $current->input());
                if ($preview->existingId !== $current->id || Arr::sortRecursive($preview->protectedValues()) !== Arr::sortRecursive($current->protected_values)) {
                    throw ValidationException::withMessages(['review' => __('sequences::progress.stale')]);
                }
                $dates = $preview->dates;
            } else {
                $current->update(['ended_at' => now()]);
            }
            $this->resolve->execute($run, $approve, $actor->id, CurrentSource::get()->value, $dates);
        });
    }
}
