<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Data\ListQuery;
use App\Enums\CrmEntity;
use App\Mcp\Schema\CustomAttributeSchema;
use App\Mcp\Tools\Concerns\BoundsToManyIncludes;
use App\Mcp\Tools\Concerns\ChecksTokenAbility;
use App\Mcp\Tools\Concerns\HasReadOnlyToolAnnotations;
use App\Mcp\Tools\Concerns\LinksRecords;
use App\Mcp\Tools\Concerns\SerializesRelatedModels;
use App\Models\User;
use App\Queries\CustomAttributeFilterSchema;
use App\Queries\EntityFilters;
use App\Queries\FilterErrors;
use App\Queries\FilterTree;
use App\Queries\ViewerZone;
use App\Support\CustomAttributes\IncludedCustomAttributes;
use App\Support\CustomAttributes\WorkspaceCustomAttributes;
use Closure;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tool;
use Spatie\QueryBuilder\Exceptions\InvalidIncludeQuery;
use Spatie\QueryBuilder\Exceptions\InvalidQuery;
use stdClass;

abstract class BaseListTool extends Tool
{
    use BoundsToManyIncludes;
    use ChecksTokenAbility;
    use HasReadOnlyToolAnnotations;
    use LinksRecords;
    use SerializesRelatedModels;

    private const int MAX_PER_PAGE = 25;

    private const int RELATED_RECORDS_PER_ITEM = 10;

    /** @var list<string> */
    private const array ARGUMENTS = ['filter', 'sort', 'include', 'fields', 'compact_links', 'per_page', 'page'];

    /** @var list<string> */
    private const array CUSTOM_ATTRIBUTE_RELATIONS = ['customAttributeValues', 'outgoingLinks', 'incomingLinks'];

    abstract protected function entity(): CrmEntity;

    /** @return class-string<JsonResource> */
    abstract protected function resourceClass(): string;

    public function schema(JsonSchema $schema): array
    {
        return [
            'filter' => $schema->object()->description(EntityFilters::grammar($this->entity()).' '.CustomAttributeSchema::filterGuide(resolve(GetCrmSchemaTool::class)->name()).' Example: '.CustomAttributeFilterSchema::json(EntityFilters::example($this->entity())).'.'),
            'sort' => $schema->object()->description('Sort by field. Properties: field (string), direction (asc|desc).'),
            'include' => $schema->array()->items($schema->string())->description('Related records or relationship counts to expand, from: '.implode(', ', $this->includes()).'. A to-many relationship returns at most '.self::RELATED_RECORDS_PER_ITEM.' records per item, newest first, and relationship_meta gives its total.'),
            'fields' => $schema->array()->items($schema->string())->description('Return only these attributes: '.implode(', ', $this->nativeFields()).' or custom_attributes.CODE for an active attribute. IDs, URLs and included counts stay. Omit for full detail.'),
            'compact_links' => $schema->boolean()->description('Return linked records with just ID, name and opportunity stage when available.'),
            'per_page' => $schema->integer()->description('Results per page (default '.ListQuery::DEFAULT_PER_PAGE.', max '.self::MAX_PER_PAGE.').')->default(ListQuery::DEFAULT_PER_PAGE),
            'page' => $schema->integer()->description('Page number (max '.number_format(ListQuery::MAX_PAGE).').')->default(1),
        ];
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return [
            'items' => $schema->array()->items($schema->object())->required(),
            'page' => $schema->integer()->required(),
            'per_page' => $schema->integer()->required(),
            'total' => $schema->integer()->required(),
            'has_more' => $schema->boolean()->required(),
            'next_page' => $schema->integer()->nullable()->required(),
        ];
    }

    public function handle(Request $request): Response|ResponseFactory
    {
        if (($denied = $this->denyIfTokenCannot('read')) instanceof Response) {
            return $denied;
        }

        /** @var User $user */
        $user = auth()->user();

        $selectableFields = $this->selectableFields($user);

        $validated = $request->validate([
            'filter' => ['sometimes', Rule::requiredIf(is_string($request->get('filter'))), $this->objectRule()],
            'sort' => ['sometimes', 'array:field,direction', 'required_array_keys:field'],
            'sort.field' => ['string'],
            'sort.direction' => ['sometimes', 'string', Rule::in(['asc', 'desc'])],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:'.self::MAX_PER_PAGE],
            'page' => ['sometimes', 'integer', 'min:1', 'max:'.ListQuery::MAX_PAGE],
            'include' => ['sometimes', 'array', 'list', 'max:20'],
            'include.*' => ['string', 'distinct'],
            'fields' => ['filled', 'array', 'list'],
            'fields.*' => ['bail', 'required', 'string', 'distinct', Rule::in($selectableFields)],
            'compact_links' => ['filled', 'boolean:strict'],
        ], [
            'fields.*.in' => 'Unknown field :input. Use one of: '.implode(', ', $selectableFields).'.',
        ]);

        FilterTree::rejectUnknownArguments($request->all(), self::ARGUMENTS);

        /** @var list<string> $requestedIncludes */
        $requestedIncludes = $validated['include'] ?? [];
        $boundedIncludes = array_values(array_intersect($this->toManyIncludes($requestedIncludes), $this->includes()));

        try {
            $results = resolve($this->entity()->query())->paginate(
                $user,
                $this->listQuery($request, $validated, $user, array_values(array_diff($requestedIncludes, $boundedIncludes))),
            );
        } catch (ValidationException $exception) {
            return Response::error(FilterErrors::located($exception));
        } catch (InvalidIncludeQuery $e) {
            return Response::error(FilterErrors::includeMessage($e));
        } catch (InvalidQuery $e) {
            return Response::error($e->getMessage());
        }

        if (FilterTree::conditions($validated['filter'] ?? [], 'company_history') !== []) {
            $targets = array_map(static fn (CrmEntity $entity): string => $entity->relationName(), CrmEntity::linkable());
            $boundedIncludes = array_values(array_unique([...$boundedIncludes, ...$targets]));
        }

        $relationshipMeta = $this->loadBoundedIncludes(new EloquentCollection($results->items()), $boundedIncludes);
        $items = $this->items($results, $user, $relationshipMeta, $this->keptAttributes($validated, $requestedIncludes), $validated['compact_links'] ?? false);

        return Response::structured(['items' => $items, ...$this->pageOf($results)]);
    }

    /** @return list<string> */
    private function nativeFields(): array
    {
        return [...array_diff($this->entity()->query()::fields(), ['id', 'creator_id']), 'creation_source'];
    }

    /** @return list<string> */
    private function selectableFields(User $user): array
    {
        $custom = resolve(WorkspaceCustomAttributes::class)->forEntity($user->currentWorkspace, $this->entity()->value)
            ->where('active', true)->pluck('code')->map(static fn (string $code): string => 'custom_attributes.'.$code);

        return [...$this->nativeFields(), ...$custom->values()->all()];
    }

    /**
     * @param  array<string, mixed>  $validated
     * @param  list<string>  $requestedIncludes
     * @return list<string>
     */
    private function keptAttributes(array $validated, array $requestedIncludes): array
    {
        /** @var list<string> $fields */
        $fields = $validated['fields'] ?? [];

        if ($fields === []) {
            return [];
        }

        $counts = array_filter($requestedIncludes, static fn (string $include): bool => str_ends_with($include, 'Count'));

        return [...$fields, ...array_map(Str::snake(...), array_values($counts))];
    }

    /** @param list<string> $fields */
    private function selectedAttributes(stdClass $attributes, array $fields): stdClass
    {
        $selected = Arr::only((array) $attributes, $fields);

        foreach ($fields as $field) {
            if (str_starts_with($field, 'custom_attributes.')) {
                $code = substr($field, strlen('custom_attributes.'));
                $selected['custom_attributes'] ??= new stdClass;
                $selected['custom_attributes']->{$code} = $attributes->custom_attributes->{$code} ?? null;
            }
        }

        return (object) $selected;
    }

    /**
     * @param  CursorPaginator<int, Model>|LengthAwarePaginator<int, Model>  $results
     * @param  array<array-key, array<string, array{returned: int, total: int, truncated: bool}>>  $relationshipMeta
     * @param  list<string>  $fields
     * @return array<int, mixed>
     */
    private function items(CursorPaginator|LengthAwarePaginator $results, User $user, array $relationshipMeta, array $fields, bool $compactLinks): array
    {
        /** @var class-string<JsonResource> $resourceClass */
        $resourceClass = $this->resourceClass();

        $records = $results->items();
        $collection = $resourceClass::collection($results);
        $decoded = json_decode($collection->toJson(JSON_PRETTY_PRINT));
        $items = isset($decoded->data) && is_array($decoded->data)
            ? $decoded->data
            : (is_array($decoded) ? $decoded : []);

        $relationshipMap = null;

        foreach ($records as $index => $model) {
            $item = $items[$index];

            $this->linkRecord($item, $model, $user);

            if ($fields !== []) {
                $item->attributes = $this->selectedAttributes($item->attributes, $fields);
            }

            foreach ($model->getRelations() as $relation => $relatedData) {
                if (in_array($relation, self::CUSTOM_ATTRIBUTE_RELATIONS, true)) {
                    continue;
                }

                $relationshipMap ??= $this->resolveRelationshipMap($resourceClass, $model);

                $item->{$relation} = $this->serializeRelation($model, $relation, $relationshipMap, $compactLinks);
            }

            if (isset($relationshipMeta[$model->getKey()])) {
                $item->relationship_meta = $relationshipMeta[$model->getKey()];
            }
        }

        return $items;
    }

    /**
     * @param  CursorPaginator<int, Model>|LengthAwarePaginator<int, Model>  $results
     * @return array{page?: int, per_page?: int, total?: int, has_more?: bool, next_page?: int|null}
     */
    private function pageOf(CursorPaginator|LengthAwarePaginator $results): array
    {
        if (! $results instanceof LengthAwarePaginator) {
            return [];
        }

        return [
            'page' => $results->currentPage(),
            'per_page' => $results->perPage(),
            'total' => $results->total(),
            'has_more' => $results->hasMorePages(),
            'next_page' => $results->hasMorePages() ? $results->currentPage() + 1 : null,
        ];
    }

    private function objectRule(): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail): void {
            $isObject = is_array($value) && ($value === [] || ! array_is_list($value));

            if (! $isObject) {
                $fail("The {$attribute} field must be an object.");
            }
        };
    }

    /** @return list<string> */
    private function includes(): array
    {
        return $this->entity()->query()::includes();
    }

    /**
     * @param  EloquentCollection<int, Model>  $records
     * @param  list<string>  $relations
     * @return array<array-key, array<string, array{returned: int, total: int, truncated: bool}>>
     */
    private function loadBoundedIncludes(EloquentCollection $records, array $relations): array
    {
        if ($relations === [] || $records->isEmpty()) {
            return [];
        }

        $records->loadCount($relations);
        $records->load(array_fill_keys($relations, $this->newestFirst(self::RELATED_RECORDS_PER_ITEM)));

        IncludedCustomAttributes::load($records, $relations);

        return $records->mapWithKeys(fn (Model $record): array => [
            $record->getKey() => collect($relations)->mapWithKeys(function (string $relation) use ($record): array {
                $total = (int) $record->getAttribute("{$relation}_count");

                return [$relation => [
                    'returned' => $record->getRelation($relation)->count(),
                    'total' => $total,
                    'truncated' => $total > self::RELATED_RECORDS_PER_ITEM,
                ]];
            })->all(),
        ])->all();
    }

    /**
     * @param  array<string, mixed>  $validated
     * @param  list<string>  $includes
     */
    private function listQuery(Request $request, array $validated, User $user, array $includes): ListQuery
    {
        return new ListQuery(
            filter: FilterTree::trimmed($request->get('filter')),
            sort: $this->sortExpression($request->get('sort')),
            include: $includes === [] ? null : $includes,
            perPage: (int) ($validated['per_page'] ?? ListQuery::DEFAULT_PER_PAGE),
            page: (int) ($validated['page'] ?? 1),
            viewerZone: ViewerZone::lenient($user->effectiveTimezone()),
        );
    }

    private function sortExpression(mixed $sort): ?string
    {
        if (! is_array($sort) || ! isset($sort['field'])) {
            return null;
        }

        $direction = ($sort['direction'] ?? 'asc') === 'desc' ? '-' : '';

        return $direction.$sort['field'];
    }
}
