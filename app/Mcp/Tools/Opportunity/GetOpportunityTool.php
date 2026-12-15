<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Opportunity;

use App\Concerns\OperatesOnCrmEntity;
use App\Enums\CrmEntity;
use App\Http\Resources\V1\OpportunityResource;
use App\Mcp\Tools\BaseShowTool;
use Illuminate\Http\Resources\Json\JsonResource;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;

#[Title('Get Opportunity')]
#[Description('Read one opportunity (deal) by id with all its fields, including stage and amount. Use include to add its company, contact, tasks and notes.')]
final class GetOpportunityTool extends BaseShowTool
{
    use OperatesOnCrmEntity;

    protected function entity(): CrmEntity
    {
        return CrmEntity::Opportunity;
    }

    /** @return class-string<JsonResource> */
    protected function resourceClass(): string
    {
        return OpportunityResource::class;
    }

    /** @return array<int, string> */
    protected function allowedIncludes(): array
    {
        return ['creator', 'company', 'contact', 'tasks', 'notes', 'tasksCount', 'notesCount'];
    }
}
