<?php

declare(strict_types=1);

namespace App\Queries\Crm;

use App\Enums\CrmEntity;
use App\Models\Scopes\WorkspaceScope;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

final readonly class RecentRecordsQuery
{
    /**
     * @param  list<array{type: string, id: string}>  $references
     * @return Collection<int, Model>
     */
    public function get(User $user, array $references): Collection
    {
        $records = collect($references)
            ->groupBy('type')
            ->flatMap(fn (Collection $group, string $type): Collection => $this->records($user, CrmEntity::from($type), array_values($group->pluck('id')->all())))
            ->filter(static fn (Model $record): bool => $user->can('view', $record))
            ->keyBy(static fn (Model $record): string => $record->getMorphClass().':'.$record->getKey());

        return collect($references)
            ->map(static fn (array $reference): ?Model => $records->get("{$reference['type']}:{$reference['id']}"))
            ->filter()
            ->values();
    }

    /**
     * @param  list<string>  $ids
     * @return Collection<int, Model>
     */
    private function records(User $user, CrmEntity $entity, array $ids): Collection
    {
        return $entity->model()::query()
            ->withoutGlobalScope(WorkspaceScope::class)
            ->whereBelongsTo($user->currentWorkspace)
            ->whereKey($ids)
            ->with(match ($entity) {
                CrmEntity::Company => ['media', 'domainValue'],
                CrmEntity::People => ['media', 'company'],
                CrmEntity::Opportunity => ['company'],
                CrmEntity::Task, CrmEntity::Note => [],
            })
            ->get()
            ->toBase();
    }
}
