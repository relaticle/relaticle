<?php

declare(strict_types=1);

namespace App\Queries\Concerns;

use App\Data\ListQuery;
use App\Enums\CrmEntity;
use App\Models\Scopes\WorkspaceScope;
use App\Models\User;
use App\Queries\CustomAttributeFilterSchema;
use App\Queries\EntityFilters;
use App\Queries\FilterErrors;
use App\Queries\FilterTree;
use App\Support\CustomAttributes\IncludedCustomAttributes;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use LogicException;
use Spatie\QueryBuilder\AllowedSort;
use Spatie\QueryBuilder\QueryBuilder;
use Spatie\QueryBuilder\Sorts\Sort;
use UnexpectedValueException;

trait ListsEntity
{
    public static function entity(): CrmEntity
    {
        return array_find(CrmEntity::cases(), static fn (CrmEntity $entity): bool => $entity->query() === static::class)
            ?? throw new LogicException(static::class.' is not the list query of any CrmEntity case.');
    }

    /** @return list<string> */
    public static function sorts(): array
    {
        return [...static::nativeSorts(), ...array_keys(static::customSorts())];
    }

    /** @return list<string> */
    private static function nativeSorts(): array
    {
        return [static::entity()->titleColumn(), 'created_at', 'updated_at'];
    }

    /** @return array<string, class-string<Sort<Model>>> */
    protected static function customSorts(): array
    {
        return [];
    }

    /** @return list<string> the model scopes that decide which records the list holds */
    protected static function scopes(): array
    {
        return [];
    }

    /** @return QueryBuilder<Model> */
    public function for(User $user, ListQuery $list): QueryBuilder
    {
        $entity = static::entity();
        $model = $entity->model();

        abort_unless($user->can('viewAny', $model), 403);

        FilterTree::validate($list->filter, $entity);

        $builder = QueryBuilder::for($model, $list->toRequest());
        $builder->scopes(['withCustomAttributeValues', ...static::scopes()]);
        $builder->withoutGlobalScope(WorkspaceScope::class)->whereBelongsTo($user->currentWorkspace);

        return $builder
            ->allowedFilters(...new EntityFilters($user, $list->viewerZone)->for($entity))
            ->allowedFields(...static::fields())
            ->allowedIncludes(...static::includes())
            ->allowedSorts(
                ...static::nativeSorts(),
                ...($list->cursor ? [] : array_map(
                    /** @param class-string<Sort<Model>> $sort */
                    fn (string $name, string $sort): AllowedSort => AllowedSort::custom($name, new $sort($user)),
                    array_keys(static::customSorts()),
                    static::customSorts(),
                )),
                ...($list->cursor ? [] : new CustomAttributeFilterSchema()->allowedSorts($user, $entity->value)),
            )
            ->defaultSort('-created_at');
    }

    /** @return CursorPaginator<int, Model>|LengthAwarePaginator<int, Model> */
    public function paginate(User $user, ListQuery $list): CursorPaginator|LengthAwarePaginator
    {
        $page = $this->page($user, $list);

        IncludedCustomAttributes::load(new Collection($page->items()), static::includes());

        return $page;
    }

    /** @return CursorPaginator<int, Model>|LengthAwarePaginator<int, Model> */
    private function page(User $user, ListQuery $list): CursorPaginator|LengthAwarePaginator
    {
        $ordered = $this->for($user, $list)->orderBy('id');

        if (! $list->cursor) {
            return $ordered->paginate($list->perPage, ['*'], 'page', $list->page);
        }

        try {
            return $ordered->cursorPaginate($list->perPage);
        } catch (UnexpectedValueException) {
            // A cursor holds the columns of the sort it was issued under, and the paginator throws when one is missing.
            throw FilterErrors::at('cursor', __('validation.filter.cursor'));
        }
    }
}
