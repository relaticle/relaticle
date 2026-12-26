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
use App\Queries\Crm\SearchRecordsQuery;
use App\Support\CanonicalRecordUrl;
use App\Support\PhoneSearch;
use App\Support\RichTextSearch;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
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

    private const int SNIPPET_LENGTH = 140;

    private const int SNIPPET_LEAD = 40;

    public function __construct(private readonly CanonicalRecordUrl $urls, private readonly SearchRecordsQuery $records) {}

    public function schema(JsonSchema $schema): array
    {
        return [
            'query' => $schema->string()->description('Search query (case-insensitive substring match across names, titles, record ids, and the values of text, long text, rich text, email, phone, link, domain, and color custom attributes, so note bodies and task descriptions match). The closest names come first. Fields that link records are not searched here: filter a list tool by the link field instead, which matches the linked record by name. Max 255 chars.')->required(),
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
        $query = trim((string) $validated['query']);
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
            $hits = $this->records->forEntity($user, $entity, $query, $limit + 1);

            $truncated[$type] = $hits->count() > $limit;
            $hits = $hits->take($limit);
            $hits->reject(fn (Model $hit): bool => mb_stripos((string) $hit->getAttribute($field), $query) !== false)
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
                    'snippet' => $this->snippet($hit, $title, $query),
                ];
            }
        }

        return Response::structured([
            'results' => $results,
            'count' => count($results),
            'truncated' => $truncated,
        ]);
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

            if (! $field instanceof CustomAttribute || $field->settings->encrypted || in_array($field->type, SearchRecordsQuery::EXCLUDED_CUSTOM_ATTRIBUTE_TYPES, true)) {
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
}
