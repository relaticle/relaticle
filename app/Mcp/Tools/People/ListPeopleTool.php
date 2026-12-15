<?php

declare(strict_types=1);

namespace App\Mcp\Tools\People;

use App\Enums\CrmEntity;
use App\Http\Resources\V1\PeopleResource;
use App\Mcp\Tools\BaseListTool;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;

#[Title('List People')]
#[Description('List people (contacts) a page at a time, filtered and sorted. Use it for a set of people, such as everyone at one company or those added this week. To find one person by name or email, use search.')]
final class ListPeopleTool extends BaseListTool
{
    protected function entity(): CrmEntity
    {
        return CrmEntity::People;
    }

    protected function resourceClass(): string
    {
        return PeopleResource::class;
    }
}
