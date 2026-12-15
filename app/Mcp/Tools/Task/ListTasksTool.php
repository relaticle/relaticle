<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Task;

use App\Enums\CrmEntity;
use App\Http\Resources\V1\TaskResource;
use App\Mcp\Tools\BaseListTool;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;

#[Title('List Tasks')]
#[Description('List tasks a page at a time, filtered and sorted. Use it for "my tasks", tasks assigned to a member, or tasks linked to a company, person or opportunity.')]
final class ListTasksTool extends BaseListTool
{
    protected function entity(): CrmEntity
    {
        return CrmEntity::Task;
    }

    protected function resourceClass(): string
    {
        return TaskResource::class;
    }
}
