<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Actions;

use App\Enums\CrmEntity;
use App\Models\Scopes\WorkspaceScope;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Relaticle\Sequences\Data\EnrollmentInput;
use Relaticle\Sequences\Models\Proposal;
use Relaticle\Sequences\Models\Sequence;
use Relaticle\Sequences\Models\SequenceVersion;
use Relaticle\Sequences\Notifications\DecisionNeededNotification;
use Relaticle\Sequences\Queries\EnrollmentPreviewQuery;

final readonly class ResolveProposal
{
    public function __construct(private EnrollmentPreviewQuery $previews, private EnrollRecord $enroll, private RefreshDecisionAlert $alert) {}

    public function execute(User $user, Proposal $proposal, bool $accept): ?string
    {
        return DB::transaction(function () use ($user, $proposal, $accept): ?string {
            $workspace = $user->currentWorkspace;
            $actor = User::query()->memberOf($workspace)->find($user->id)?->setRelation('currentWorkspace', $workspace);
            $sequenceId = Proposal::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $workspace->id)->whereKey($proposal->id)->valueOrFail('sequence_id');
            $sequence = Sequence::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $workspace->id)->whereKey($sequenceId)->firstOrFail();
            abort_unless($actor && $actor->can('enroll', $sequence), 403);

            return $accept ? $this->accept($actor, $proposal->id) : $this->dismiss($actor, $sequence, $proposal->id);
        });
    }

    private function dismiss(User $actor, Sequence $sequence, string $id): ?string
    {
        $row = Proposal::query()->visibleTo($actor)->lockForUpdate()->findOrFail($id);
        if ($row->state === Proposal::OPEN) {
            $row->update(['state' => Proposal::DISMISSED, 'resolved_by' => $actor->id, 'resolved_at' => now()]);
            $this->alert->execute($sequence, DecisionNeededNotification::PROPOSALS);
        }

        return $row->enrollment_id;
    }

    // Takes no proposal lock: enrolling settles the open proposals of its record under its own locks, in the order every other start takes them.
    private function accept(User $actor, string $id): ?string
    {
        $row = Proposal::query()->visibleTo($actor)->findOrFail($id);
        if ($row->state === Proposal::OPEN) {
            try {
                $enrollmentId = $this->enrolled($actor, $row);
            } catch (ValidationException $refusal) {
                // A second click carries a newer preview, so its request is refused although the first one started the run.
                return $row->refresh()->enrollment_id ?? throw $refusal;
            }
            Proposal::query()->withoutGlobalScope(WorkspaceScope::class)->whereKey($row->id)->where('state', Proposal::OPEN)
                ->update(['state' => Proposal::ACCEPTED, 'enrollment_id' => $enrollmentId, 'resolved_by' => $actor->id, 'resolved_at' => now()]);
            $row->refresh();
        }
        throw_if($row->state === Proposal::DISMISSED, $this->refusal(__('sequences::progress.changed')));

        return $row->enrollment_id;
    }

    private function enrolled(User $actor, Proposal $row): string
    {
        $workspaceId = $actor->currentWorkspace->id;
        $sequence = Sequence::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $workspaceId)->findOrFail($row->sequence_id);
        $version = SequenceVersion::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $workspaceId)->find($sequence->published_version_id);
        throw_unless($version, $this->refusal(__('sequences::editor.publish_first')));
        $input = fn (?string $approval = null, ?string $restart = null): EnrollmentInput => new EnrollmentInput(
            CrmEntity::from($row->target_type), $row->target_id, "$row->target_type:$row->target_id", $row->recipient_id, ownerId: $actor->id,
            previewAt: now()->getTimestamp(), approval: $approval, restartAfter: $restart);
        $preview = $this->previews->preview($actor, $version, $input());
        throw_if($preview->lacksAddress($version->definition->sendsMail()), $this->refusal(__('sequences::trigger.unclear_recipient')));
        $restart = $preview->restartId;
        if ($restart !== null) {
            $preview = $this->previews->preview($actor, $version, $input(restart: $restart));
        }
        throw_if($preview->reasons !== [], $this->refusal($preview->reasons[0] ?? ''));

        $result = $this->enroll->execute($actor, $version, $input($preview->approval($version->id), $restart), "proposal:$row->id");

        return $result->enrollmentId ?? throw $this->refusal(__('sequences::progress.changed'));
    }

    private function refusal(string $reason): ValidationException
    {
        return ValidationException::withMessages(['proposal' => $reason]);
    }
}
