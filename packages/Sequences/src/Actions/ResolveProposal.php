<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Actions;

use App\Enums\CrmEntity;
use App\Models\Scopes\WorkspaceScope;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Relaticle\Sequences\Data\EnrollmentInput;
use Relaticle\Sequences\Models\Proposal;
use Relaticle\Sequences\Models\Sequence;
use Relaticle\Sequences\Models\SequenceVersion;
use Relaticle\Sequences\Queries\AuthorityQuery;
use Relaticle\Sequences\Queries\EnrollmentPreviewQuery;

final readonly class ResolveProposal
{
    public function __construct(private EnrollmentPreviewQuery $previews, private EnrollRecord $enroll) {}

    public function execute(User $user, Proposal $proposal, bool $accept): ?string
    {
        return DB::transaction(function () use ($user, $proposal, $accept): ?string {
            $workspace = $user->currentWorkspace;
            $actor = User::query()->memberOf($workspace)->find($user->id)?->setRelation('currentWorkspace', $workspace);
            abort_unless($actor && $actor->can('viewAny', Sequence::class) && $actor->can('create', Task::class), 403);
            $row = Proposal::query()->visibleTo($actor)->lockForUpdate()->findOrFail($proposal->id);
            if ($row->state !== Proposal::OPEN) {
                return $row->enrollment_id;
            }
            if (! $accept) {
                $row->update(['state' => Proposal::DISMISSED, 'resolved_by' => $actor->id, 'resolved_at' => now()]);

                return null;
            }

            $sequence = Sequence::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $workspace->id)->findOrFail($row->sequence_id);
            $version = SequenceVersion::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $workspace->id)->find($sequence->published_version_id);
            $refuse = static fn (string $reason): ValidationException => ValidationException::withMessages(['proposal' => $reason]);
            throw_unless($version, $refuse(__('sequences::editor.publish_first')));
            $input = fn (?string $address = null, ?string $approval = null, ?string $restart = null): EnrollmentInput => new EnrollmentInput(
                CrmEntity::from($row->target_type), $row->target_id, "$row->target_type:$row->target_id", $row->recipient_id, $address, $actor->id,
                previewAt: now()->getTimestamp(), approval: $approval, restartAfter: $restart);
            $preview = $this->previews->preview($actor, $version, $input());
            throw_if($preview->lacksAddress(AuthorityQuery::sendsMail($version->definition)), $refuse(__('sequences::trigger.unclear_recipient')));
            $address = $preview->onlyAddress();
            $restart = $preview->restartId;
            if ($address !== null || $restart !== null) {
                $preview = $this->previews->preview($actor, $version, $input($address, restart: $restart));
            }
            throw_if($preview->reasons !== [], $refuse($preview->reasons[0] ?? ''));

            $result = $this->enroll->execute($actor, $version, $input($address, $preview->approval($version->id), $restart), "proposal:$row->id");
            throw_if($result->enrollmentId === null, $refuse(__('sequences::progress.changed')));
            if ($row->refresh()->state === Proposal::OPEN) {
                $row->update(['state' => Proposal::ACCEPTED, 'enrollment_id' => $result->enrollmentId, 'resolved_by' => $actor->id, 'resolved_at' => now()]);
            }

            return $result->enrollmentId;
        });
    }
}
