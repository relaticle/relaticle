<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Opportunity;

use App\Enums\CrmEntity;
use App\Http\Resources\V1\OpportunityResource;
use App\Mcp\Tools\BaseListTool;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;

#[Title('List Opportunities')]
#[Description('List opportunities (deals) and the total matching across pages. Tasks and notes count only direct links. For open deals without an open task, filter with {"is_open":{"$eq":true},"$not":{"tasks":{"is_open":{"$eq":true}}}}. Pass the same filter to aggregate-opportunities-tool for amounts by stage or company.')]
final class ListOpportunitiesTool extends BaseListTool
{
    protected function entity(): CrmEntity
    {
        return CrmEntity::Opportunity;
    }

    protected function resourceClass(): string
    {
        return OpportunityResource::class;
    }
}
