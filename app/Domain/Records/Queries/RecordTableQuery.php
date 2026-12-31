<?php

declare(strict_types=1);

namespace App\Domain\Records\Queries;

use App\Domain\Records\Data\RecordTableRows;
use App\Domain\Records\Data\RowGroup;
use App\Domain\Records\Data\TableColumn;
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

final readonly class RecordTableQuery
{
    /**
     * The page the rows ask for, or the last one when the records of that page are gone.
     *
     * @return LengthAwarePaginator<int, Model>
     */
    public function paginate(CrmEntity $entity, User $user, Workspace $workspace, RecordTableRows $rows): LengthAwarePaginator
    {
        $query = $this->for($entity, $user, $workspace, $rows)
            ->with(['creator', ...RecordsQuery::relations($entity)])
            ->when(
                array_any($rows->attributes, static fn (CustomAttribute $attribute): bool => $attribute->requiresRelationship()),
                static fn (Builder $query): Builder => $query->with(['outgoingLinks', 'incomingLinks']),
            );
        $page = $query->paginate($rows->perPage, ['*'], 'page', $rows->page);

        return $page->isEmpty() && $page->total() > 0 ? $query->paginate($rows->perPage, ['*'], 'page', $page->lastPage()) : $page;
    }

    /**
     * @return Builder<Model>
     */
    public function for(CrmEntity $entity, User $user, Workspace $workspace, RecordTableRows $rows): Builder
    {
        $table = $entity->table();

        return $this->matching($entity, $user, $workspace, $rows)->latest("{$table}.created_at")->orderByDesc("{$table}.id");
    }

    /**
     * The records that pass the filters, in no order but the one the rows ask for.
     *
     * @return Builder<Model>
     */
    public function matching(CrmEntity $entity, User $user, Workspace $workspace, RecordTableRows $rows): Builder
    {
        abort_unless($user->can('viewAny', $entity->model()), 403);
        $table = $entity->table();

        $query = $entity->model()::query()
            ->withoutGlobalScope(WorkspaceScope::class)
            ->where("{$table}.workspace_id", $workspace->getKey());

        match ($rows->deleted) {
            'included' => $query->withoutGlobalScope(SoftDeletingScope::class),
            'only' => $query->withoutGlobalScope(SoftDeletingScope::class)->whereNotNull("{$table}.deleted_at"),
            default => $query,
        };

        new TreeFilter($entity, $user, $rows->zone)($query, $rows->conditions, 'conditions');

        if ($rows->group instanceof RowGroup) {
            $this->sortBy($table, $query, $rows->group->column, $rows->group->direction);
        }

        foreach ($rows->sorts as $sort) {
            $this->sortBy($table, $query, $sort['column'], $sort['direction']);
        }

        return $query;
    }

    /**
     * @return array{position: int, previous: string|null, next: string|null, total: int}|null
     */
    public function place(CrmEntity $entity, User $user, Workspace $workspace, RecordTableRows $rows, string $id, int $position): ?array
    {
        $table = $entity->table();
        $query = $this->for($entity, $user, $workspace, $rows)->toBase();
        $ids = static fn (int $offset, int $limit): array => array_values($query->clone()->offset($offset)->limit($limit)->pluck("{$table}.id")->all());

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
    private function sortBy(string $table, Builder $query, TableColumn $column, string $direction): void
    {
        if ($column->attribute instanceof CustomAttribute) {
            new CustomAttributeSort($column->attribute)($query, $direction === 'desc', $column->name);

            return;
        }

        match ($column->name) {
            'accountOwner.name' => $query->orderBy($this->memberName("{$table}.account_owner_id"), $direction),
            'company.name' => $query->orderBy(
                Company::query()->withoutGlobalScope(WorkspaceScope::class)->select('name')->whereColumn('companies.id', "{$table}.company_id")->limit(1),
                $direction,
            ),
            'creator.name' => $query->orderBy($this->memberName("{$table}.creator_id"), $direction),
            default => $query->orderBy("{$table}.{$column->name}", $direction),
        };
    }

    /**
     * @return Builder<User>
     */
    private function memberName(string $foreignKey): Builder
    {
        return User::query()->select('name')->whereColumn('users.id', $foreignKey)->limit(1);
    }
}
