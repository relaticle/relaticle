<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Actions;

use App\Enums\CrmEntity;
use App\Models\Scopes\WorkspaceScope;
use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Relaticle\Sequences\Data\BatchInput;
use Relaticle\Sequences\Jobs\EnrollBatchJob;
use Relaticle\Sequences\Models\EnrollmentBatch;
use Relaticle\Sequences\Models\Sequence;
use Relaticle\Sequences\Models\SequenceVersion;
use Relaticle\Sequences\Queries\EnrollmentPreviewQuery;

final readonly class StartEnrollmentBatch
{
    public function __construct(private EnrollmentPreviewQuery $previews) {}

    /** @param array<string, string> $sources the type of each record, by its id */
    public function execute(User $user, SequenceVersion $version, string $batchId, array $sources, ?string $startsOn = null, ?string $mailboxId = null): EnrollmentBatch
    {
        $workspace = $user->currentWorkspace;
        abort_unless($workspace && $user->can('operate', Sequence::class), 403);
        $version = SequenceVersion::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $workspace->id)->findOrFail($version->id);
        $sequence = Sequence::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $workspace->id)->findOrFail($version->sequence_id);
        abort_unless($user->can('enroll', $sequence), 403);
        Validator::make(['batch' => $batchId, 'types' => $sources, 'records' => array_keys($sources), 'starts_on' => $startsOn, 'mailbox' => $mailboxId], [
            'batch' => ['required', 'ulid'],
            'types.*' => [Rule::enum(CrmEntity::class)],
            'records' => ['required', 'max:'.EnrollmentBatch::MAX_RECORDS],
            'records.*' => ['ulid'],
            'starts_on' => ['nullable', 'date_format:Y-m-d'],
            'mailbox' => ['nullable', 'ulid'],
        ])->validate();

        $batch = EnrollmentBatch::query()->withoutGlobalScope(WorkspaceScope::class)->find($batchId);
        if (! $batch instanceof EnrollmentBatch) {
            $refusals = $this->previews->refusals($user, $version, $mailboxId ?: null);
            throw_if($refusals !== [], ValidationException::withMessages(['batch' => $refusals]));
            $batch = EnrollmentBatch::query()->withoutGlobalScope(WorkspaceScope::class)->createOrFirst(['id' => $batchId], [
                'workspace_id' => $workspace->id, 'sequence_id' => $version->sequence_id, 'version_id' => $version->id, 'user_id' => $user->id,
                'input' => new BatchInput($sources, $startsOn ?: null, $mailboxId ?: null), 'total' => count($sources),
            ]);
        }
        abort_unless($batch->workspace_id === $workspace->id && $batch->user_id === $user->id, 404);
        if ($batch->finished_at === null) {
            dispatch(new EnrollBatchJob($workspace->id, $batch->id))->afterCommit();
        }

        return $batch;
    }
}
