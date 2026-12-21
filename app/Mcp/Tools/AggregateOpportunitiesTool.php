<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Mcp\Tools\Concerns\ChecksTokenAbility;
use App\Mcp\Tools\Concerns\HasReadOnlyToolAnnotations;
use App\Models\User;
use App\Queries\Opportunities\OpportunityAggregatesQuery;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;

#[Title('Aggregate Opportunities')]
#[Description('Aggregate opportunity counts and amounts by stage or company, with optional creation-date bounds. Each row and total_amount count every opportunity, won and lost included. open_count and open_amount are the open pipeline, next to won_amount and lost_amount. The open values and won_amount are null when no stage is marked won. lost_amount is null when no stage is marked lost, and lost deals then count as open.')]
final class AggregateOpportunitiesTool extends Tool
{
    use ChecksTokenAbility;
    use HasReadOnlyToolAnnotations;

    public function __construct(
        private readonly OpportunityAggregatesQuery $aggregate,
    ) {}

    public function schema(JsonSchema $schema): array
    {
        return [
            'group_by' => $schema->string()->description('Group opportunities by stage or company.')->required(),
            'date_from' => $schema->string()->description('Include opportunities created on or after this date (YYYY-MM-DD).'),
            'date_to' => $schema->string()->description('Include opportunities created on or before this date (YYYY-MM-DD).'),
        ];
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return [
            'group_by' => $schema->string()->required(),
            'rows' => $schema->array()->items($schema->object())->required(),
            'total_count' => $schema->integer()->required(),
            'total_amount' => $schema->number()->required(),
            'open_count' => $schema->integer()->nullable()->required(),
            'open_amount' => $schema->number()->nullable()->required(),
            'won_amount' => $schema->number()->nullable()->required(),
            'lost_amount' => $schema->number()->nullable()->required(),
            'truncated' => $schema->boolean()->required(),
        ];
    }

    public function handle(Request $request): Response|ResponseFactory
    {
        if (($denied = $this->denyIfTokenCannot('read')) instanceof Response) {
            return $denied;
        }

        $validated = $request->validate([
            'group_by' => ['required', 'string', Rule::in(['stage', 'company'])],
            'date_from' => ['sometimes', 'date_format:Y-m-d'],
            'date_to' => ['sometimes', 'date_format:Y-m-d', 'after_or_equal:date_from'],
        ]);

        /** @var User $user */
        $user = $request->user();

        return Response::structured($this->aggregate->get(
            $user,
            $validated['group_by'],
            $validated['date_from'] ?? null,
            $validated['date_to'] ?? null,
        ));
    }
}
