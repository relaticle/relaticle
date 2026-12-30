<?php

declare(strict_types=1);

namespace App\Domain\Records\Queries;

use App\Domain\Records\Data\RecordTableRows;
use App\Domain\Records\Data\TableColumn;
use App\Models\CustomAttribute;
use App\Models\Scopes\WorkspaceScope;
use App\Models\User;
use App\Models\Workspace;
use App\Queries\Filters\TreeFilter;
use App\Queries\Sorts\CustomAttributeSort;
use App\Web\Records\Enums\RecordPage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Pagination\LengthAwarePaginator;

final readonly class RecordTableQuery
{
    /**
     * @return LengthAwarePaginator<int, Model>
     */
    public function paginate(RecordPage $records, User $user, Workspace $workspace, RecordTableRows $rows): LengthAwarePaginator
    {
        return $this->for($records, $user, $workspace, $rows)
            ->with(['creator', ...$records->relations()])
            ->when(
                array_any($rows->attributes, static fn (CustomAttribute $attribute): bool => $attribute->requiresRelationship()),
                static fn (Builder $query): Builder => $query->with(['outgoingLinks', 'incomingLinks']),
            )
            ->paginate($rows->perPage, ['*'], 'page', $rows->page);
    }

    /**
     * @return Builder<Model>
     */
    public function for(RecordPage $records, User $user, Workspace $workspace, RecordTableRows $rows): Builder
    {
        abort_unless($user->can('viewAny', $records->entity()->model()), 403);
        $table = $records->entity()->table();

        $query = $records->entity()->model()::query()
            ->withoutGlobalScope(WorkspaceScope::class)
            ->where("{$table}.workspace_id", $workspace->getKey());

        match ($rows->deleted) {
            'included' => $query->withoutGlobalScope(SoftDeletingScope::class),
            'only' => $query->withoutGlobalScope(SoftDeletingScope::class)->whereNotNull("{$table}.deleted_at"),
            default => $query,
        };

        new TreeFilter($records->entity(), $user, $rows->zone)($query, $rows->conditions, 'conditions');

        foreach ($rows->sorts as $sort) {
            $this->sort($table, $query, $sort['column'], $sort['direction']);
        }

        return $query->latest("{$table}.created_at")->orderByDesc("{$table}.id");
    }

    /**
     * @return array{position: int, previous: string|null, next: string|null, total: int}|null
     */
    public function place(RecordPage $records, User $user, Workspace $workspace, RecordTableRows $rows, string $id, int $position): ?array
    {
        $table = $records->entity()->table();
        $query = $this->for($records, $user, $workspace, $rows)->toBase();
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
    private function sort(string $table, Builder $query, TableColumn $column, string $direction): void
    {
        if ($column->attribute instanceof CustomAttribute) {
            new CustomAttributeSort($column->attribute)($query, $direction === 'desc', $column->name);

            return;
        }

        match ($column->name) {
            'accountOwner.name' => $query->orderBy($this->memberName("{$table}.account_owner_id"), $direction),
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
