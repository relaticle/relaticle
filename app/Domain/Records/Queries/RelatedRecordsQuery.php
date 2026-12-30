<?php

declare(strict_types=1);

namespace App\Domain\Records\Queries;

use App\Domain\Records\Data\RelatedRows;
use App\Domain\Records\Data\TableColumn;
use App\Enums\CrmEntity;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\CustomAttributeValue;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\User;
use App\Queries\Sorts\CustomAttributeSort;
use App\Support\LikePattern;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;

/**
 * The people, tasks and notes of one record.
 */
final readonly class RelatedRecordsQuery
{
    private const int SEARCH_WORDS = 50;

    /**
     * @return LengthAwarePaginator<int, Model>
     */
    public function paginate(User $user, Company|People|Opportunity $owner, CrmEntity $entity, RelatedRows $rows): LengthAwarePaginator
    {
        $query = $this->matching($user, $owner, $entity, $rows->search, $rows->searched)->with([
            'customAttributeValues.customAttribute.options',
            ...match ($entity) {
                CrmEntity::People => ['media'],
                CrmEntity::Task => ['assignees'],
                default => [],
            },
        ]);

        if ($rows->sort?->attribute instanceof CustomAttribute) {
            new CustomAttributeSort($rows->sort->attribute)($query, $rows->direction === 'desc', $rows->sort->name);
        } elseif ($rows->sort instanceof TableColumn) {
            $query->orderBy("{$entity->table()}.{$rows->sort->name}", $rows->direction);
        }

        return $query->orderBy("{$entity->table()}.id")->paginate($rows->perPage, ['*'], 'page', $rows->page);
    }

    /**
     * @param  list<CustomAttribute>  $searched
     * @return list<string>
     */
    public function ids(User $user, Company|People|Opportunity $owner, CrmEntity $entity, string $search, array $searched): array
    {
        return array_values($this->matching($user, $owner, $entity, $search, $searched)->pluck("{$entity->table()}.id")->all());
    }

    /**
     * @param  list<string>  $ids
     * @return Collection<int, Model>
     */
    public function find(User $user, Company|People|Opportunity $owner, CrmEntity $entity, array $ids): Collection
    {
        return $this->for($user, $owner, $entity)->findMany($ids);
    }

    /**
     * @param  list<CustomAttribute>  $searched
     * @return Builder<Model>
     */
    private function matching(User $user, Company|People|Opportunity $owner, CrmEntity $entity, string $search, array $searched): Builder
    {
        $query = $this->for($user, $owner, $entity);

        foreach (Str::of($search)->squish()->explode(' ', self::SEARCH_WORDS)->filter() as $word) {
            $this->search($query, $entity, $searched, $word);
        }

        return $query;
    }

    /**
     * @return Builder<Model>
     */
    private function for(User $user, Company|People|Opportunity $owner, CrmEntity $entity): Builder
    {
        abort_unless($user->can('view', $owner) && $user->can('viewAny', $entity->model()), 403);

        $query = $entity->model()::query();

        return match (true) {
            $entity !== CrmEntity::People => $query->whereHas(CrmEntity::from($owner->getMorphClass())->relationName(), static fn (Builder $owners): Builder => $owners->withoutGlobalScope(SoftDeletingScope::class)->whereKey($owner->getKey())),
            $owner instanceof Company => $query->where('people.company_id', $owner->getKey()),
            default => abort(404),
        };
    }

    /**
     * @param  Builder<Model>  $query
     * @param  list<CustomAttribute>  $attributes
     */
    private function search(Builder $query, CrmEntity $entity, array $attributes, string $word): void
    {
        $pattern = '%'.LikePattern::escape($word).'%';

        $query->where(static function (Builder $any) use ($entity, $attributes, $pattern, $word): void {
            $any->where("{$entity->table()}.{$entity->titleColumn()}", 'ilike', $pattern);

            if ($entity === CrmEntity::Task) {
                $any->orWhereHas('assignees', static fn (Builder $members): Builder => $members->where('users.name', 'ilike', $pattern));
            }

            foreach ($attributes as $attribute) {
                $any->orWhereHas('customAttributeValues', static function (Builder $values) use ($attribute, $word): void {
                    /** @var Builder<CustomAttributeValue> $values */
                    $values->containingText($attribute, $word);
                });
            }
        });
    }
}
