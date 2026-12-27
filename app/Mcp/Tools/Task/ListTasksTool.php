<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Task;

use App\Enums\CrmEntity;
use App\Http\Resources\V1\TaskResource;
use App\Mcp\Tools\BaseListTool;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;

#[Title('List Tasks')]
#[Description('List tasks by assignee, status or direct links to companies, people or opportunities. For company-wide history, filter by company_history. Each matching task shows the records it links to directly.')]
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
