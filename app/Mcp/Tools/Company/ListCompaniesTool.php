<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Company;

use App\Enums\CrmEntity;
use App\Http\Resources\V1\CompanyResource;
use App\Mcp\Tools\BaseListTool;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;

#[Title('List Companies')]
#[Description('List companies a page at a time, filtered and sorted. Use it for a set of companies, such as those a member owns, those added this week, or those matching a custom attribute. To find one company by name, use search.')]
final class ListCompaniesTool extends BaseListTool
{
    protected function entity(): CrmEntity
    {
        return CrmEntity::Company;
    }

    protected function resourceClass(): string
    {
        return CompanyResource::class;
    }
}
