<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Jobs;

use App\Enums\CreationSource;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CurrentSource;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Backoff;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Relaticle\Sequences\Actions\ActAsSystem;
use Relaticle\Sequences\Actions\EnrollRecord;
use Relaticle\Sequences\Data\EnrollmentInput;
use Relaticle\Sequences\Data\EnrollmentPreview;
use Relaticle\Sequences\Models\EnrollmentBatch;
use Relaticle\Sequences\Models\SequenceVersion;
use Relaticle\Sequences\Queries\EnrollmentBatchQuery;
use Relaticle\Sequences\Queries\EnrollmentPreviewQuery;
use Symfony\Component\HttpKernel\Exception\HttpException;

#[Tries(3)]
#[Timeout(280)]
#[Backoff(10)]
final class EnrollBatchJob implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $workspaceId,
        public readonly string $batchId,
        public readonly int $offset = 0,
    ) {
        $this->onQueue('imports');
    }

    public function handle(ActAsSystem $system): void
    {
        $workspace = Workspace::query()->find($this->workspaceId);
        if (! $workspace instanceof Workspace) {
            return;
        }
        $goesOn = false;
        $system->execute($workspace, function () use ($workspace, &$goesOn): void {
            $batch = EnrollmentBatch::query()->whereNull('finished_at')->find($this->batchId);
            $goesOn = $batch instanceof EnrollmentBatch && $this->enrolled($workspace, $batch);
        });
        if ($goesOn) {
            $this->next();
        }
    }

    // A group that cannot finish, whatever stopped it, holds back nobody after it.
    public function failed(): void
    {
        $this->next();
    }

    private function next(): void
    {
        dispatch(new self($this->workspaceId, $this->batchId, $this->offset + EnrollmentBatch::GROUP));
    }

    private function enrolled(Workspace $workspace, EnrollmentBatch $batch): bool
    {
        $user = $batch->user_id === null ? null : User::query()->memberOf($workspace)->find($batch->user_id);
        $goesOn = false;
        if ($user instanceof User) {
            $user->forceFill(['current_workspace_id' => $workspace->id])->setRelation('currentWorkspace', $workspace);
            Auth::guard('web')->setUser($user);
            try {
                CurrentSource::during(CreationSource::WEB, fn () => $this->enroll($user, $batch));
                $goesOn = $this->offset + EnrollmentBatch::GROUP < $batch->total;
            } catch (HttpException) {
                // The member may no longer enroll, or the plan ended, so nobody else starts.
            }
        }
        EnrollmentBatch::query()->whereKey($batch->id)->whereNull('finished_at')
            ->update([...resolve(EnrollmentBatchQuery::class)->totals($batch, ! $goesOn), 'finished_at' => $goesOn ? null : now()]);

        return $goesOn;
    }

    private function enroll(User $user, EnrollmentBatch $batch): void
    {
        $ids = array_slice(array_keys($batch->input->sources), $this->offset, EnrollmentBatch::GROUP);
        $ids = array_values(array_diff($ids, array_keys(resolve(EnrollmentBatchQuery::class)->answers($batch, $ids))));
        if ($ids === []) {
            return;
        }
        $version = SequenceVersion::query()->findOrFail($batch->version_id);
        foreach ($this->inputs($user, $batch, $version, $ids) as $id => $input) {
            // Read again for each record, because the plan may end while the batch runs.
            $user->setRelation('currentWorkspace', $user->currentWorkspace?->fresh());
            try {
                resolve(EnrollRecord::class)->execute($user, $version, $input, $batch->requestId($id), batchId: $batch->id);
            } catch (ModelNotFoundException|ValidationException) {
                // It changed or was deleted since the preview. Without an answer it counts as one that needs a choice.
            }
        }
    }

    /**
     * Only a record that needs no choice carries an approval, and EnrollRecord starts nothing without one.
     *
     * @param  list<string>  $ids
     * @return array<string, EnrollmentInput>
     */
    private function inputs(User $user, EnrollmentBatch $batch, SequenceVersion $version, array $ids): array
    {
        $previews = resolve(EnrollmentPreviewQuery::class);
        $at = $batch->created_at->getTimestamp();
        $inputs = [];
        foreach ($ids as $id) {
            $inputs[$id] = $batch->input->record($id, $user->id, $at);
        }
        $rows = $previews->previewMany($user, $version, $inputs);
        $only = array_filter(array_map(static fn (EnrollmentPreview $row): ?string => $row->onlyPerson(), $rows));
        if ($only !== []) {
            foreach ($only as $id => $person) {
                $inputs[$id] = $batch->input->record($id, $user->id, $at, $person);
            }
            $rows = $previews->previewMany($user, $version, $inputs);
        }
        foreach ($rows as $id => $row) {
            $inputs[$id] = $batch->input->record($id, $user->id, $at, $inputs[$id]->recipientId,
                $row->target ? $row->target->getMorphClass().':'.$row->target->getKey() : null,
                $row->unclear($version->definition) === null ? $row->approval($version->id) : null);
        }

        return $inputs;
    }
}
