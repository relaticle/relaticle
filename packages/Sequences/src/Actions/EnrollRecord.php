<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Actions;

use App\Models\Scopes\WorkspaceScope;
use App\Models\User;
use App\Support\CurrentSource;
use App\Support\Database\AdvisoryLock;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Relaticle\EmailIntegration\Data\AgentConnection;
use Relaticle\Sequences\Data\EnrollmentInput;
use Relaticle\Sequences\Data\EnrollmentResult;
use Relaticle\Sequences\Data\SequenceOperation;
use Relaticle\Sequences\Execution\Actions\StartRun;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Models\Proposal;
use Relaticle\Sequences\Models\Sequence;
use Relaticle\Sequences\Models\SequenceVersion;
use Relaticle\Sequences\Notifications\DecisionNeededNotification;
use Relaticle\Sequences\Queries\EnrollmentPreviewQuery;
use Relaticle\Sequences\Queries\RecordChangesQuery;

final readonly class EnrollRecord
{
    public function __construct(
        private AdvisoryLock $requests,
        private LockEnrollment $enrollments,
        private EnrollmentPreviewQuery $previews,
        private StartRun $start,
        private RecordChangesQuery $changes,
        private RefreshDecisionAlert $alert,
    ) {}

    public function execute(User $user, SequenceVersion $version, EnrollmentInput $input, string $requestId, ?AgentConnection $connection = null, ?string $batchId = null): EnrollmentResult
    {
        $workspace = $user->currentWorkspace;
        abort_unless($workspace && $user->can('operate', Sequence::class), 403);
        $version = SequenceVersion::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $workspace->id)->findOrFail($version->id);
        Validator::make(['request' => $requestId], ['request' => ['required', 'max:255']])->validate();
        $key = ['workspace_id' => $workspace->id, 'actor_id' => $user->id, 'request_id' => $requestId];
        $intent = $input->intent($version->id);

        return $this->requests->transactional('enroll-request:'.implode(':', $key), function () use ($user, $version, $input, $key, $intent, $connection, $batchId): EnrollmentResult {
            $previous = DB::table('sequence_enrollment_requests')->where($key)->first();
            if ($previous) {
                $this->authorize($user, $version);
                if ($previous->intent !== $intent) {
                    throw ValidationException::withMessages(['request' => __('sequences::progress.conflict')]);
                }
                if ($previous->enrollment_id) {
                    Enrollment::query()->visibleTo($user)->findOrFail($previous->enrollment_id);
                }

                return new EnrollmentResult($previous->disposition, $previous->reason, $previous->enrollment_id);
            }

            $result = $this->enrollments->execute($version, $input, fn (): EnrollmentResult => $this->enroll($user, $version, $input, $connection, $batchId));
            DB::table('sequence_enrollment_requests')->insert([
                ...$key, 'intent' => $intent, 'disposition' => $result->disposition, 'reason' => $result->reason,
                'enrollment_id' => $result->enrollmentId, 'created_at' => now(),
            ]);

            return $result;
        });
    }

    private function authorize(User $user, SequenceVersion $version): void
    {
        $actor = User::query()->inWorkspace($user->currentWorkspace->id)->find($user->id);
        $actor?->setRelation('currentWorkspace', $user->currentWorkspace);
        $sequence = Sequence::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $version->workspace_id)->findOrFail($version->sequence_id);
        abort_unless($actor instanceof User && $actor->can('enroll', $sequence), 403);
    }

    private function enroll(User $user, SequenceVersion $version, EnrollmentInput $input, ?AgentConnection $connection, ?string $batchId): EnrollmentResult
    {
        $this->authorize($user, $version);
        $preview = $this->previews->preview($user, $version, $input, $connection);
        if ($preview->existingId) {
            $existing = Enrollment::query()->visibleTo($user)->findOrFail($preview->existingId);

            return new EnrollmentResult('existing', 'existing', $existing->id);
        }
        if ($preview->reasons || ! $preview->target || ! $preview->owner instanceof User || ! $preview->dates) {
            return new EnrollmentResult($preview->disposition(), 'ineligible');
        }
        if ($input->previewAt === null || ! $input->target || ! $input->ownerId
            || ($connection instanceof AgentConnection && $input->previewAt < now()->getTimestamp() - SequenceOperation::PREVIEW_MAX_AGE_SECONDS)
            || ($input->approval !== $preview->approval($version->id) && $input->approval !== $preview->withOverlap(false)->approval($version->id))) {
            return new EnrollmentResult('review', 'changed');
        }

        $reason = $preview->overlap ? 'overlap' : ($input->restartAfter ? 'restarted' : 'started');
        $run = $this->start->execute($version->workspace_id, $version->id, $preview->dates, $preview->overlap,
            $user->id, CurrentSource::get()->value, $reason);
        $enrollment = Enrollment::query()->create([
            'workspace_id' => $version->workspace_id,
            'sequence_id' => $version->sequence_id,
            'run_id' => $run->id,
            'source_type' => $input->sourceType->value,
            'source_id' => $input->sourceId,
            'target_type' => $preview->target->getMorphClass(),
            'target_id' => $preview->target->getKey(),
            'owner_id' => $preview->owner->id,
            'recipient_id' => $preview->recipient?->id,
            'address' => $preview->address,
            'overrides' => $input->overrides,
            'connected_account_id' => $input->mailboxId ?: null,
            'starts_on' => $input->startsOn ?: null,
            'batch_id' => $batchId,
            'protected_values' => $preview->protectedValues(),
            'baselines' => $preview->baselines ?: null,
            'field_values' => $this->changes->snapshot($preview->target, $preview->steps, $version->definition->timezone) ?: null,
            ...($connection?->isCredential() === true && $version->definition->sendsMail()
                ? ['credential_user_id' => $user->id, ...$connection->credential()] : []),
        ]);

        // A run that starts for a proposed record answers its proposal, whoever started it and from wherever.
        $answered = Proposal::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $version->workspace_id)->where('sequence_id', $version->sequence_id)
            ->where('target_type', $enrollment->target_type)->where('target_id', $enrollment->target_id)->where('state', Proposal::OPEN)->update(['state' => Proposal::ACCEPTED, 'enrollment_id' => $enrollment->id, 'resolved_by' => $user->id, 'resolved_at' => now()]);
        if ($answered > 0) {
            $sequence = Sequence::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $version->workspace_id)->findOrFail($version->sequence_id);
            $this->alert->execute($sequence, DecisionNeededNotification::PROPOSALS);
        }

        return new EnrollmentResult($preview->overlap ? 'pending' : 'started', $reason, $enrollment->id);
    }
}
