<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Actions;

use App\Enums\CreationSource;
use App\Models\Scopes\WorkspaceScope;
use App\Models\User;
use App\Support\CurrentSource;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Relaticle\EmailIntegration\EmailIntegrationServiceProvider;
use Relaticle\Sequences\Models\PlanApproval;
use Relaticle\Sequences\Models\Sequence;
use Relaticle\Sequences\Models\SequenceVersion;
use Relaticle\Sequences\Queries\AuthorityQuery;
use Relaticle\Sequences\Queries\PlanTermsQuery;

final readonly class ActivatePlan
{
    public function __construct(private PlanTermsQuery $terms) {}

    public function execute(User $user, SequenceVersion $version, string $reviewedDigest): PlanApproval
    {
        $workspace = $user->currentWorkspace;
        abort_unless($workspace && CurrentSource::get() === CreationSource::WEB, 403);

        return DB::transaction(function () use ($user, $workspace, $version, $reviewedDigest): PlanApproval {
            $actor = User::query()->memberOf($workspace)->findOrFail($user->id)->setRelation('currentWorkspace', $workspace);
            $version = SequenceVersion::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $workspace->id)->findOrFail($version->id);
            $sequence = Sequence::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $workspace->id)
                ->lockForUpdate()->findOrFail($version->sequence_id);
            abort_unless($actor->can('activate', $sequence), 403);

            throw_if(AuthorityQuery::sendsMail($version->definition) && ! EmailIntegrationServiceProvider::enabled(),
                ValidationException::withMessages(['authority' => __('sequences::authority.no_integration')]));
            $stale = ValidationException::withMessages(['authority' => __('sequences::authority.stale')]);
            throw_unless($sequence->published_version_id === $version->id && AuthorityQuery::isUnattended($version->definition), $stale);
            $terms = $this->terms->forVersion($version);
            throw_unless(hash_equals($terms->digest(), $reviewedDigest), $stale);

            $live = PlanApproval::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $workspace->id)
                ->where('version_id', $version->id)->whereNull('revoked_at')->lockForUpdate()->first();
            if ($live?->digest === $terms->digest() && $live->activated_by === $actor->id) {
                return $live;
            }
            $live?->update(['revoked_at' => now(), 'revoked_by' => $actor->id]);

            return PlanApproval::query()->create([
                'workspace_id' => $workspace->id, 'sequence_id' => $sequence->id, 'version_id' => $version->id,
                'activated_by' => $actor->id, 'digest' => $terms->digest(), 'terms' => $terms->toArray(),
            ]);
        });
    }
}
