<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Billing\Queries;

use App\Models\Company;
use App\Models\Note;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\PersonalAccessToken;
use App\Models\Scopes\WorkspaceScope;
use App\Models\Task;
use App\Models\Workspace;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Laravel\Passport\Token;
use Relaticle\Chat\Models\AgentConversationMessage;
use Relaticle\Cloud\Billing\Data\TrialUsage;

final readonly class TrialUsageQuery
{
    public function forWorkspace(Workspace $workspace): TrialUsage
    {
        $id = (string) $workspace->getKey();
        $since = $workspace->pro_trial_used_at;

        return new TrialUsage(
            records: $this->records($id, $since),
            questions: AgentConversationMessage::query()
                ->typed()
                ->whereNull('superseded_at')
                ->inWorkspace($id)
                ->where($this->since($since))
                ->count(),
            usedApi: $this->usedApi($id, $since),
        );
    }

    private function records(string $workspaceId, ?CarbonInterface $since): int
    {
        $since = $this->since($since);

        return Company::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $workspaceId)->ownData()->where($since)->count()
            + People::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $workspaceId)->ownData()->where($since)->count()
            + Opportunity::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $workspaceId)->ownData()->where($since)->count()
            + Task::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $workspaceId)->ownData()->where($since)->count()
            + Note::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $workspaceId)->ownData()->where($since)->count();
    }

    private function usedApi(string $workspaceId, ?CarbonInterface $since): bool
    {
        return PersonalAccessToken::query()->where('workspace_id', $workspaceId)->whereNotNull('last_used_at')->where($this->since($since, 'last_used_at'))->exists()
            || Token::query()->where('workspace_id', $workspaceId)->where($this->since($since))->exists();
    }

    private function since(?CarbonInterface $since, string $column = 'created_at'): Closure
    {
        return static function (Builder $query) use ($since, $column): void {
            if ($since instanceof CarbonInterface) {
                $query->where($column, '>=', $since);
            }
        };
    }
}
