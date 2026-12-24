<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Note;

use App\Enums\CrmEntity;
use App\Http\Resources\V1\NoteResource;
use App\Mcp\Tools\BaseListTool;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;

#[Title('List Notes')]
#[Description('List notes by date or direct links to companies, people or opportunities. For company-wide history, filter by company_history. Each note shows the records it links to directly. To find a note by its words, use search.')]
final class ListNotesTool extends BaseListTool
{
    protected function entity(): CrmEntity
    {
        return CrmEntity::Note;
    }

    protected function resourceClass(): string
    {
        return NoteResource::class;
    }
}
