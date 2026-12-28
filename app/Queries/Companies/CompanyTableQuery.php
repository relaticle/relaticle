<?php

declare(strict_types=1);

namespace App\Queries\Companies;

use App\Data\CompanyTableRows;
use App\Data\TableColumn;
use App\Enums\CrmEntity;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\Scopes\WorkspaceScope;
use App\Models\User;
use App\Models\Workspace;
use App\Queries\Filters\TreeFilter;
use App\Queries\Sorts\CustomAttributeSort;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Pagination\LengthAwarePaginator;

final readonly class CompanyTableQuery
{
    /**
     * @return LengthAwarePaginator<int, Model>
     */
    public function paginate(User $user, Workspace $workspace, CompanyTableRows $rows): LengthAwarePaginator
    {
        return $this->for($user, $workspace, $rows)
            ->with(['creator', 'accountOwner', 'media', 'domainValue', 'customAttributeValues.customAttribute.options'])
            ->when(
                array_any($rows->attributes, static fn (CustomAttribute $attribute): bool => $attribute->requiresRelationship()),
                static fn (Builder $query): Builder => $query->with(['outgoingLinks', 'incomingLinks']),
            )
            ->paginate($rows->perPage, ['*'], 'page', $rows->page);
    }

    /**
     * @return Builder<Model>
     */
    public function for(User $user, Workspace $workspace, CompanyTableRows $rows): Builder
    {
        abort_unless($user->can('viewAny', Company::class), 403);

        $query = CrmEntity::Company->model()::query()
            ->withoutGlobalScope(WorkspaceScope::class)
            ->where('companies.workspace_id', $workspace->getKey());

        match ($rows->deleted) {
            'included' => $query->withoutGlobalScope(SoftDeletingScope::class),
            'only' => $query->withoutGlobalScope(SoftDeletingScope::class)->whereNotNull('companies.deleted_at'),
            default => $query,
        };

        new TreeFilter(CrmEntity::Company, $user, $rows->zone)($query, $rows->conditions, 'conditions');

        foreach ($rows->sorts as $sort) {
            $this->sort($query, $sort['column'], $sort['direction']);
        }

        return $query->latest('companies.created_at')->orderByDesc('companies.id');
    }

    /**
     * @return array{position: int, previous: string|null, next: string|null, total: int}|null
     */
    public function place(User $user, Workspace $workspace, CompanyTableRows $rows, string $id, int $position): ?array
    {
        $query = $this->for($user, $workspace, $rows)->toBase();
        $ids = static fn (int $offset, int $limit): array => array_values($query->clone()->offset($offset)->limit($limit)->pluck('companies.id')->all());

        $around = static function (int $position) use ($ids, $id): ?array {
            $start = max($position - 1, 0);
            $near = $ids($start, 3);
            $at = $position - $start;

            return ($near[$at] ?? null) === $id ? ['position' => $position, 'previous' => $near[$at - 1] ?? null, 'next' => $near[$at + 1] ?? null] : null;
        };

        $first = ($rows->page - 1) * $rows->perPage;
        $place = $around($position) ?? $around($first + (int) array_search($id, $ids($first, $rows->perPage), true));

        return $place === null ? null : [...$place, 'total' => $query->getCountForPagination()];
    }

    /**
     * @param  Builder<Model>  $query
     * @param  'asc'|'desc'  $direction
     */
    private function sort(Builder $query, TableColumn $column, string $direction): void
    {
        if ($column->attribute instanceof CustomAttribute) {
            new CustomAttributeSort($column->attribute)($query, $direction === 'desc', $column->name);

            return;
        }

        match ($column->name) {
            'accountOwner.name' => $query->orderBy($this->memberName('account_owner_id'), $direction),
            'creator.name' => $query->orderBy($this->memberName('creator_id'), $direction),
            default => $query->orderBy("companies.{$column->name}", $direction),
        };
    }

    /**
     * @return Builder<User>
     */
    private function memberName(string $foreignKey): Builder
    {
        return User::query()->select('name')->whereColumn('users.id', "companies.{$foreignKey}")->limit(1);
    }
}
