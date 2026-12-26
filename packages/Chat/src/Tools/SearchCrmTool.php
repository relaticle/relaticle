<?php

declare(strict_types=1);

namespace Relaticle\Chat\Tools;

use App\Enums\CrmEntity;
use App\Models\User;
use App\Queries\Crm\SearchRecordsQuery;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\Model;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

final readonly class SearchCrmTool implements Tool
{
    private const array FIELDS = [
        'companies' => ['id', 'name', 'created_at'],
        'people' => ['id', 'name', 'company_id', 'created_at'],
        'opportunities' => ['id', 'name', 'company_id', 'created_at'],
        'tasks' => ['id', 'title', 'created_at'],
        'notes' => ['id', 'title', 'created_at'],
    ];

    public function __construct(private SearchRecordsQuery $records) {}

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
        // Clamped at both ends like BaseReadListTool's per_page: limit 0 fetched one
        // row, sliced it away and then reported truncated=true, telling the model there
        // were more matches while handing it none.
        $limit = max(1, min((int) ($request['limit'] ?? 5), 10));
        /** @var User $user */
        $user = auth()->user();
        $results = [];

        foreach (CrmEntity::cases() as $entity) {
            $fields = self::FIELDS[$entity->relationName()];

            $results[$entity->relationName()] = $this->records
                ->forEntity($user, $entity, (string) $request->string('query'), $limit + 1)
                ->map(fn (Model $record): array => $record->only($fields))
                ->all();
        }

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
}
