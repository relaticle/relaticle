<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Mcp\Tools\Concerns\ChecksTokenAbility;
use App\Mcp\Tools\Concerns\HasReadOnlyToolAnnotations;
use App\Models\User;
use App\Queries\Crm\CrmSummaryQuery;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;

#[Title('Get CRM Summary')]
#[Description('Get the workspace at a glance: record counts, opportunity count and value by stage, the open pipeline (open_count and total_open_value) next to total_won_value and total_lost_value, and how many tasks are overdue or due this week in the user\'s timezone. Use it for "how is my pipeline" or "what is overdue" before listing records. The open values and total_won_value are null when no stage is marked won. total_lost_value is null when no stage is marked lost, and lost deals then count as open.')]
final class GetCrmSummaryTool extends Tool
{
    use ChecksTokenAbility;
    use HasReadOnlyToolAnnotations;

    public function __construct(
        private readonly CrmSummaryQuery $summary,
    ) {}

    public function schema(JsonSchema $schema): array
    {
        return [];
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return [
            'as_of' => $schema->object()->required(),
            'companies' => $schema->object()->required(),
            'people' => $schema->object()->required(),
            'opportunities' => $schema->object()->required(),
            'tasks' => $schema->object()->required(),
            'notes' => $schema->object()->required(),
        ];
    }

    public function handle(Request $request): Response|ResponseFactory
    {
        if (($denied = $this->denyIfTokenCannot('read')) instanceof Response) {
            return $denied;
        }

        /** @var User $user */
        $user = $request->user();

        return Response::structured($this->summary->get($user));
    }
}
