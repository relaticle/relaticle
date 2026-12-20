<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Enums\CrmEntity;
use App\Enums\CustomAttributeType;
use App\Mcp\Tools\Concerns\ChecksTokenAbility;
use App\Mcp\Tools\Concerns\HasReadOnlyToolAnnotations;
use App\Models\CustomAttribute;
use App\Models\CustomAttributeValue;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CanonicalRecordUrl;
use App\Support\LikePattern;
use App\Support\PhoneSearch;
use App\Support\RichTextSearch;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;

#[Name('search')]
#[Title('Search CRM')]
#[Description('Find companies, people, opportunities, tasks and notes by name, email, phone, domain or text in a note or task. Use it first when the user names a record, such as "the Acme deal" or "Maria at Acme", to get its id, or asks what the CRM knows about someone. Each result carries the record id that the get tools take, a snippet of the text that matched, and a canonical URL that fetch opens and ChatGPT Company Knowledge can cite.')]
final class SearchTool extends Tool
{
    use ChecksTokenAbility;
    use HasReadOnlyToolAnnotations;

    /** @var list<string> */
    private const array EXCLUDED_CUSTOM_ATTRIBUTE_TYPES = [
        'select',
        'status',
        'multi-select',
        'radio',
        'checkbox-list',
        'tags-input',
    ];

    private const int SNIPPET_LENGTH = 140;

    private const int SNIPPET_LEAD = 40;

    public function __construct(private readonly CanonicalRecordUrl $urls) {}

    public function schema(JsonSchema $schema): array
    {
        return [
            'query' => $schema->string()->description('Search query (case-insensitive substring match across names, titles, and the values of text, long text, rich text, email, phone, link, domain, and color custom attributes, so note bodies and task descriptions match). Fields that link records are not searched here: filter a list tool by the link field instead, which matches the linked record by name. Max 255 chars.')->required(),
            'limit' => $schema->integer()->description('Max results per entity (default 5, max 20). Total payload up to 5×limit across companies, people, opportunities, tasks, and notes.')->default(5),
        ];
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return [
            'results' => $schema->array()->items($schema->object())->required(),
            'count' => $schema->integer()->required(),
            'truncated' => $schema->object()->required(),
        ];
    }

    // A link field's value row would hold a record id nobody types. It is left out by its
    // definition, not its type key, because two field types link records.
    private function relationshipSlot(QueryBuilder $query): QueryBuilder
    {
        $table = (string) config('custom-attributes.database.table_names.custom_attribute_relationships');

        return $query->selectRaw('1')
            ->from($table)
            ->where(function (QueryBuilder $slot) use ($table): void {
                $slot->whereColumn("{$table}.from_field_id", 'cf.id')
                    ->orWhereColumn("{$table}.to_field_id", 'cf.id');
            });
    }

    public function handle(Request $request): Response|ResponseFactory
    {
        if (($denied = $this->denyIfTokenCannot('read')) instanceof Response) {
            return $denied;
        }

        /** @var User $user */
        $user = auth()->user();

        $validated = $request->validate([
            'query' => ['required', 'string', 'min:1', 'max:255'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:20'],
        ]);

        $limit = (int) ($validated['limit'] ?? 5);
        $query = LikePattern::escape($validated['query']);
        $phonePattern = PhoneSearch::pattern($validated['query']);
        $workspace = $user->currentWorkspace;

        if (! $workspace instanceof Workspace) {
            return Response::error('No workspace is bound to this token.');
        }

        /** @var array<int, array{type: string, id: string, url: string, title: string, snippet: string}> $results */
        $results = [];

        /** @var array<string, bool> $truncated */
        $truncated = [];

        foreach (CrmEntity::cases() as $entity) {
            $field = $entity->titleColumn();
            $type = $entity->urlType();
            $hits = $this->matches($entity, $query, $phonePattern, $workspace, $limit + 1);

            $truncated[$type] = $hits->count() > $limit;
            $hits = $hits->take($limit);
            $hits->reject(fn (Model $hit): bool => mb_stripos((string) $hit->getAttribute($field), $validated['query']) !== false)
                ->load('customAttributeValues.customAttribute');

            foreach ($hits as $hit) {
                if ($user->cannot('view', $hit)) {
                    continue;
                }

                $url = $this->urls->build($entity, (string) $hit->getKey(), $workspace);

                if ($url === null) {
                    continue;
                }

                $title = (string) $hit->getAttribute($field);

                $results[] = [
                    'type' => $type,
                    'id' => (string) $hit->getKey(),
                    'url' => $url,
                    'title' => $title,
                    'snippet' => $this->snippet($hit, $title, $validated['query']),
                ];
            }
        }

        return Response::structured([
            'results' => $results,
            'count' => count($results),
            'truncated' => $truncated,
        ]);
    }

    /**
     * @return EloquentCollection<int, Model>
     */
    private function matches(CrmEntity $entity, string $query, ?string $phonePattern, Workspace $workspace, int $limit): EloquentCollection
    {
        $field = $entity->titleColumn();

        return $entity->model()::query()
            ->where('workspace_id', $workspace->getKey())
            ->where(function (Builder $builder) use ($entity, $field, $query, $phonePattern, $workspace): void {
                $builder->where($field, 'ilike', "%{$query}%");
                $this->orMatchesCustomAttributes($builder, $entity->value, $entity->table(), $query, $phonePattern, $workspace);
            })
            ->orderBy($field)
            ->orderBy('id')
            ->limit($limit)
            ->get();
    }

    private function snippet(Model $hit, string $title, string $query): string
    {
        if (! $hit->relationLoaded('customAttributeValues')) {
            return mb_substr($title, 0, self::SNIPPET_LENGTH);
        }

        /** @var EloquentCollection<int, CustomAttributeValue> $values */
        $values = $hit->getRelation('customAttributeValues');

        foreach ($values as $value) {
            $field = $value->customAttribute;

            if (! $field instanceof CustomAttribute || $field->settings->encrypted || in_array($field->type, self::EXCLUDED_CUSTOM_ATTRIBUTE_TYPES, true)) {
                continue;
            }

            $texts = $value->getValue();

            foreach ($texts instanceof Collection ? $texts->all() : Arr::wrap($texts) as $text) {
                if (is_string($text) && ($excerpt = $this->excerpt($field->type, $text, $query)) !== null) {
                    return $excerpt;
                }
            }
        }

        return mb_substr($title, 0, self::SNIPPET_LENGTH);
    }

    private function excerpt(string $type, string $text, string $query): ?string
    {
        if ($type === CustomAttributeType::PHONE->value && PhoneSearch::matches($text, $query)) {
            return $text;
        }

        $text = $type === CustomAttributeType::RICH_EDITOR->value ? RichTextSearch::plainText($text) : $text;
        $position = mb_stripos($text, $query);

        return $position === false ? null : mb_substr($text, $this->snippetStart($text, $position), self::SNIPPET_LENGTH);
    }

    private function snippetStart(string $text, int $position): int
    {
        $start = max(0, $position - self::SNIPPET_LEAD);
        $space = $start === 0 ? false : mb_strpos(mb_substr($text, $start, $position - $start), ' ');

        return $space === false ? $start : $start + $space + 1;
    }

    /**
     * @param  Builder<Model>  $builder
     */
    private function orMatchesCustomAttributes(Builder $builder, string $entityType, string $table, string $query, ?string $phonePattern, Workspace $workspace): void
    {
        $builder->orWhereExists(function (QueryBuilder $sub) use ($entityType, $table, $query, $phonePattern, $workspace): void {
            $sub->selectRaw('1')
                ->from('custom_attribute_values as cfv')
                ->join('custom_attributes as cf', 'cf.id', '=', 'cfv.custom_attribute_id')
                ->whereColumn('cfv.entity_id', "{$table}.id")
                ->where('cfv.entity_type', $entityType)
                ->where('cfv.tenant_id', (string) $workspace->getKey())
                ->where('cf.active', true)
                ->whereNotIn('cf.type', self::EXCLUDED_CUSTOM_ATTRIBUTE_TYPES)
                ->whereNotExists(fn (QueryBuilder $slot): QueryBuilder => $this->relationshipSlot($slot))
                ->where(function (QueryBuilder $values) use ($query, $phonePattern): void {
                    $values->where(fn (QueryBuilder $plain): QueryBuilder => $plain->where('cf.type', '!=', 'rich-editor')->where('cfv.text_value', 'ilike', "%{$query}%"))
                        ->orWhereRaw(RichTextSearch::ELEMENT_CONDITION, ["%{$query}%"])
                        ->orWhere('cfv.string_value', 'ilike', "%{$query}%")
                        ->orWhereRaw(
                            "cfv.json_value is not null and json_typeof(cfv.json_value) = 'array' and exists (select 1 from json_array_elements_text(cfv.json_value) as elem(val) where elem.val ilike ?)",
                            ["%{$query}%"],
                        );

                    if ($phonePattern !== null) {
                        $values->orWhereRaw(PhoneSearch::ELEMENT_CONDITION, [$phonePattern]);
                    }
                });
        });
    }
}
