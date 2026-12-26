<?php

declare(strict_types=1);

namespace App\Queries\Crm;

use App\Enums\CrmEntity;
use App\Models\Scopes\WorkspaceScope;
use App\Models\User;
use App\Queries\Operand;
use App\Support\LikePattern;
use App\Support\PhoneSearch;
use App\Support\RichTextSearch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

final readonly class SearchRecordsQuery
{
    public const int MAX_SEARCH_LENGTH = 255;

    private const string RANK = 'search_rank';

    /**
     * Custom attribute types whose stored value is an option id, never free text.
     *
     * @var list<string>
     */
    public const array EXCLUDED_CUSTOM_ATTRIBUTE_TYPES = [
        'select',
        'status',
        'multi-select',
        'radio',
        'checkbox-list',
        'tags-input',
    ];

    /**
     * The best matches across record types. A blank search returns the records changed last.
     *
     * @param  list<CrmEntity>  $entities
     * @return Collection<int, Model>
     */
    public function get(User $user, string $search, array $entities, int $limit): Collection
    {
        return collect($entities)
            ->flatMap(fn (CrmEntity $entity): Collection => $this->forEntity($user, $entity, $search, $limit))
            ->sortBy([
                fn (Model $a, Model $b): int => $a->getAttribute(self::RANK) <=> $b->getAttribute(self::RANK),
                fn (Model $a, Model $b): int => $b->getAttribute('updated_at') <=> $a->getAttribute('updated_at'),
            ])
            ->take($limit)
            ->values();
    }

    /**
     * @return EloquentCollection<int, Model>
     */
    public function forEntity(User $user, CrmEntity $entity, string $search, int $limit): EloquentCollection
    {
        $term = Operand::string(mb_substr(trim($search), 0, self::MAX_SEARCH_LENGTH));

        if ($term === null || ! $user->can('viewAny', $entity->model())) {
            return new EloquentCollection;
        }

        $table = $entity->table();
        $title = "{$table}.{$entity->titleColumn()}";
        $pattern = LikePattern::escape($term);

        return $entity->model()::query()
            ->withoutGlobalScope(WorkspaceScope::class)
            ->whereBelongsTo($user->currentWorkspace)
            ->select("{$table}.*")
            ->selectRaw(
                "case when ? = '' then 0 when {$table}.id = ? or lower({$title}) = lower(?) then 0 when {$title} ilike ? then 1 when {$title} ilike ? then 2 else 3 end as ".self::RANK,
                [$term, Str::lower($term), $term, "{$pattern}%", "%{$pattern}%"],
            )
            ->when($term !== '', fn (Builder $records): Builder => $records->where(fn (Builder $match): Builder => $match
                ->where($title, 'ilike', "%{$pattern}%")
                ->orWhere("{$table}.id", Str::lower($term))
                ->orWhereExists(fn (QueryBuilder $values) => $this->matchingValues($values, $user, $entity, $term))))
            ->with(match ($entity) {
                CrmEntity::Company => ['media', 'domainValue'],
                CrmEntity::People => ['media', 'company'],
                CrmEntity::Opportunity => ['company'],
                CrmEntity::Task, CrmEntity::Note => [],
            })
            ->orderBy(self::RANK)
            ->latest("{$table}.updated_at")
            ->orderBy("{$table}.id")
            ->limit($limit)
            ->get();
    }

    private function matchingValues(QueryBuilder $values, User $user, CrmEntity $entity, string $term): void
    {
        $like = '%'.LikePattern::escape($term).'%';
        $phonePattern = PhoneSearch::pattern($term);

        $values->selectRaw('1')
            ->from('custom_attribute_values as cfv')
            ->join('custom_attributes as cf', 'cf.id', '=', 'cfv.custom_attribute_id')
            ->whereColumn('cfv.entity_id', "{$entity->table()}.id")
            ->where('cfv.entity_type', $entity->value)
            ->where('cfv.tenant_id', $user->currentWorkspace->getKey())
            ->where('cf.active', true)
            ->whereNotIn('cf.type', self::EXCLUDED_CUSTOM_ATTRIBUTE_TYPES)
            ->whereNotExists($this->relationshipOf(...))
            ->where(function (QueryBuilder $match) use ($like, $phonePattern): void {
                $match->where(fn (QueryBuilder $plain): QueryBuilder => $plain->where('cf.type', '!=', 'rich-editor')->where('cfv.text_value', 'ilike', $like))
                    ->orWhereRaw(RichTextSearch::ELEMENT_CONDITION, [$like])
                    ->orWhere('cfv.string_value', 'ilike', $like)
                    ->orWhereRaw(
                        "cfv.json_value is not null and json_typeof(cfv.json_value) = 'array' and exists (select 1 from json_array_elements_text(cfv.json_value) as elem(val) where elem.val ilike ?)",
                        [$like],
                    )
                    ->when($phonePattern !== null, fn (QueryBuilder $phone): QueryBuilder => $phone->orWhereRaw(PhoneSearch::ELEMENT_CONDITION, [$phonePattern]));
            });
    }

    /**
     * A field that links records holds record ids, which nobody searches by typing.
     * Left out by its definition, not by a type key: two types link records.
     */
    private function relationshipOf(QueryBuilder $relationship): void
    {
        $table = (string) config('custom-attributes.database.table_names.custom_attribute_relationships');

        $relationship->selectRaw('1')
            ->from($table)
            ->where(fn (QueryBuilder $end): QueryBuilder => $end
                ->whereColumn("{$table}.from_field_id", 'cf.id')
                ->orWhereColumn("{$table}.to_field_id", 'cf.id'));
    }
}
