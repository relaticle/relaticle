<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Opportunity;

use App\Enums\CrmEntity;
use App\Http\Resources\V1\OpportunityResource;
use App\Mcp\Tools\BaseListTool;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;

#[Title('List Opportunities')]
#[Description('List opportunities (deals) a page at a time, filtered and sorted. Use it for a set of opportunities, such as those in one stage, those for one company, or those untouched for some days. For totals by stage, use aggregate-opportunities-tool.')]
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
