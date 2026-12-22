<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Mcp\Tools\Concerns\ChecksTokenAbility;
use App\Mcp\Tools\Concerns\HasReadOnlyToolAnnotations;
use App\Models\User;
use App\Queries\FilterErrors;
use App\Queries\FilterTree;
use App\Queries\Opportunities\OpportunityAggregatesQuery;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;

#[Title('Aggregate Opportunities')]
#[Description('Count and sum all matching opportunities across pages by stage or company. Rows and total_amount include matching won and lost deals. open_count and open_amount cover the open pipeline. The open values and won_amount are null when no stage is marked won. lost_amount is null when no stage is marked lost, and lost deals then count as open.')]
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
            'filter' => $schema->object()->description('Use the same filter as list-opportunities-tool. For local calendar days, use filter.created_at alone. The UTC date bounds narrow the results further.'),
            'date_from' => $schema->string()->description('Include opportunities created on or after this UTC date (YYYY-MM-DD).'),
            'date_to' => $schema->string()->description('Include opportunities created on or before this UTC date (YYYY-MM-DD).'),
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
            'filter' => ['sometimes', Rule::requiredIf(is_string($request->get('filter'))), 'array'],
            'date_from' => ['sometimes', 'date_format:Y-m-d'],
            'date_to' => ['sometimes', 'date_format:Y-m-d', 'after_or_equal:date_from'],
        ]);
        FilterTree::rejectUnknownArguments($request->all(), ['group_by', 'filter', 'date_from', 'date_to']);

        /** @var User $user */
        $user = $request->user();

        try {
            return Response::structured($this->aggregate->get(
                $user,
                $validated['group_by'],
                $validated['date_from'] ?? null,
                $validated['date_to'] ?? null,
                FilterTree::trimmed($validated['filter'] ?? []),
            ));
        } catch (ValidationException $exception) {
            return Response::error(FilterErrors::located($exception));
        }
    }
}
