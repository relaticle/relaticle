<?php

declare(strict_types=1);

namespace Relaticle\Chat\Tools;

use App\Models\Company;
use App\Models\Note;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\Task;
use App\Models\User;
use App\Support\LikePattern;
use App\Support\PhoneSearch;
use App\Support\RichTextSearch;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

final class SearchCrmTool implements Tool
{
    /**
     * Custom attribute types whose stored value is an option id, never free text.
     *
     * @var list<string>
     */
    private const array EXCLUDED_CUSTOM_ATTRIBUTE_TYPES = [
        'select',
        'status',
        'multi-select',
        'radio',
        'checkbox-list',
        'tags-input',
    ];

    public function description(): string
    {
        return 'Search across all CRM entity types (companies, people, opportunities, tasks, notes) by keyword. '
            .'Matches names, titles, and custom attribute values such as emails, phone numbers, links, '
            .'note bodies and task descriptions. '
            .'Fields that link records are not searched: to find records by what they link to, '
            .'filter a list tool by that field, which matches the linked record by name. '
            .'When a keyword finds nothing, retry once with a shorter or singular form before saying nothing matches. '
            .'Returns at most `limit` matches per entity type: when `truncated` is true for an entity there are more, '
            .'so never state a total from these results.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'query' => $schema->string()->description('The search keyword.')->required(),
            'limit' => $schema->integer()->description('Max results per entity type (default 5).')->default(5),
        ];
    }

    public function handle(Request $request): string
    {
        $rawQuery = (string) $request->string('query');
        $query = LikePattern::escape($rawQuery);
        $phonePattern = PhoneSearch::pattern($rawQuery);
        // Clamped at both ends like BaseReadListTool's per_page: limit 0 fetched one
        // row, sliced it away and then reported truncated=true, telling the model there
        // were more matches while handing it none.
        $limit = max(1, min((int) ($request['limit'] ?? 5), 10));
        /** @var User $user */
        $user = auth()->user();
        $workspace = $user->currentWorkspace;
        $tenantId = (string) $workspace->getKey();

        $results = [
            'companies' => Company::query()
                ->whereBelongsTo($workspace)
                ->where(function (Builder $q) use ($query, $phonePattern, $tenantId): void {
                    $q->where('name', 'ilike', "%{$query}%");
                    $this->orMatchesCustomAttributes($q, 'company', 'companies', $query, $phonePattern, $tenantId);
                })
                ->limit($limit + 1)
                ->get(['id', 'name', 'created_at'])
                ->toArray(),
            'people' => People::query()
                ->whereBelongsTo($workspace)
                ->where(function (Builder $q) use ($query, $phonePattern, $tenantId): void {
                    $q->where('name', 'ilike', "%{$query}%");
                    $this->orMatchesCustomAttributes($q, 'people', 'people', $query, $phonePattern, $tenantId);
                })
                ->limit($limit + 1)
                ->get(['id', 'name', 'company_id', 'created_at'])
                ->toArray(),
            'opportunities' => Opportunity::query()
                ->whereBelongsTo($workspace)
                ->where(function (Builder $q) use ($query, $phonePattern, $tenantId): void {
                    $q->where('name', 'ilike', "%{$query}%");
                    $this->orMatchesCustomAttributes($q, 'opportunity', 'opportunities', $query, $phonePattern, $tenantId);
                })
                ->limit($limit + 1)
                ->get(['id', 'name', 'company_id', 'created_at'])
                ->toArray(),
            'tasks' => Task::query()->listed()
                ->whereBelongsTo($workspace)
                ->where(function (Builder $q) use ($query, $phonePattern, $tenantId): void {
                    $q->where('title', 'ilike', "%{$query}%");
                    $this->orMatchesCustomAttributes($q, 'task', 'tasks', $query, $phonePattern, $tenantId);
                })
                ->limit($limit + 1)
                ->get(['id', 'title', 'created_at'])
                ->toArray(),
            'notes' => Note::query()
                ->whereBelongsTo($workspace)
                ->where(function (Builder $q) use ($query, $phonePattern, $tenantId): void {
                    $q->where('title', 'ilike', "%{$query}%");
                    $this->orMatchesCustomAttributes($q, 'note', 'notes', $query, $phonePattern, $tenantId);
                })
                ->limit($limit + 1)
                ->get(['id', 'title', 'created_at'])
                ->toArray(),
        ];

        return (string) json_encode($this->withTruncation($results, $limit), JSON_UNESCAPED_SLASHES);
    }

    /**
     * @param  array<string, array<int, mixed>>  $results
     * @return array<string, mixed>
     */
    private function withTruncation(array $results, int $limit): array
    {
        // Fetched one past the cap per entity: anything still present after the
        // slice means there are more matches than shown. Without this the model
        // reads a capped list as the whole truth and states a wrong count, which
        // is the same ungrounded-number failure the list tools' `total` fixes.
        $truncated = [];

        foreach ($results as $entity => $rows) {
            $truncated[$entity] = count($rows) > $limit;
            $results[$entity] = array_slice($rows, 0, $limit);
        }

        $results['truncated'] = $truncated;

        return $results;
    }

    /**
     * Adds a single OR-EXISTS clause matching this entity's custom attribute values.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $builder
     */
    private function orMatchesCustomAttributes(Builder $builder, string $entityType, string $table, string $query, ?string $phonePattern, string $tenantId): void
    {
        $builder->orWhereExists(function (QueryBuilder $sub) use ($entityType, $table, $query, $phonePattern, $tenantId): void {
            $sub->selectRaw('1')
                ->from('custom_attribute_values as cfv')
                ->join('custom_attributes as cf', 'cf.id', '=', 'cfv.custom_attribute_id')
                ->whereColumn('cfv.entity_id', "{$table}.id")
                ->where('cfv.entity_type', $entityType)
                ->where('cfv.tenant_id', $tenantId)
                ->whereNotIn('cf.type', self::EXCLUDED_CUSTOM_ATTRIBUTE_TYPES)
                // A field that links records keeps its targets in the edge ledger, and a
                // value row there would hold a record id, which nobody searches by typing.
                // Left out by its definition, not by a type key: two types link records.
                ->whereNotExists(function (QueryBuilder $slot): void {
                    $relationships = (string) config('custom-attributes.database.table_names.custom_attribute_relationships');

                    $slot->selectRaw('1')
                        ->from($relationships)
                        ->where(function (QueryBuilder $end) use ($relationships): void {
                            $end->whereColumn("{$relationships}.from_field_id", 'cf.id')
                                ->orWhereColumn("{$relationships}.to_field_id", 'cf.id');
                        });
                })
                ->where(function (QueryBuilder $w) use ($query, $phonePattern): void {
                    $w->where(fn (QueryBuilder $plain): QueryBuilder => $plain->where('cf.type', '!=', 'rich-editor')->where('cfv.text_value', 'ilike', "%{$query}%"))
                        ->orWhereRaw(RichTextSearch::ELEMENT_CONDITION, ["%{$query}%"])
                        ->orWhere('cfv.string_value', 'ilike', "%{$query}%")
                        ->orWhereRaw(
                            "cfv.json_value is not null and json_typeof(cfv.json_value) = 'array' and exists (select 1 from json_array_elements_text(cfv.json_value) as elem(val) where elem.val ilike ?)",
                            ["%{$query}%"],
                        );

                    if ($phonePattern !== null) {
                        $w->orWhereRaw(PhoneSearch::ELEMENT_CONDITION, [$phonePattern]);
                    }
                });
        });
    }
}
