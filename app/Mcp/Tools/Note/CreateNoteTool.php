<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Note;

use App\Actions\Note\CreateNote;
use App\Concerns\OperatesOnCrmEntity;
use App\Enums\CrmEntity;
use App\Http\Resources\V1\NoteResource;
use App\Mcp\Tools\BaseCreateTool;
use App\Models\Note;
use App\Models\User;
use App\Rules\ArrayExistsForWorkspace;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;

#[Title('Create Note')]
#[Description('Record a note, such as a call summary or meeting notes, linked to companies, people or opportunities. Field codes and option labels differ per workspace, so call get-crm-schema-tool for notes before setting a custom attribute (custom field).')]
final class CreateNoteTool extends BaseCreateTool
{
    use OperatesOnCrmEntity;

    protected function actionClass(): string
    {
        return CreateNote::class;
    }

    protected function resourceClass(): string
    {
        return NoteResource::class;
    }

    protected function entity(): CrmEntity
    {
        return CrmEntity::Note;
    }

    protected function entitySchema(JsonSchema $schema): array
    {
        return [
            'title' => $schema->string()->description('The note title.')->required(),
            'company_ids' => $schema->array()->items($schema->string())->description('Company IDs to link this note to.'),
            'people_ids' => $schema->array()->items($schema->string())->description('People IDs to link this note to.'),
            'opportunity_ids' => $schema->array()->items($schema->string())->description('Opportunity IDs to link this note to.'),
        ];
    }

    protected function entityRules(User $user): array
    {
        $workspaceId = $user->currentWorkspace->getKey();

        return [
            'title' => ['required', 'string', 'max:'.Note::TITLE_MAX_LENGTH],
            'company_ids' => ['sometimes', 'array'],
            'company_ids.*' => ['string', new ArrayExistsForWorkspace('companies', 'company_ids', $workspaceId)],
            'people_ids' => ['sometimes', 'array'],
            'people_ids.*' => ['string', new ArrayExistsForWorkspace('people', 'people_ids', $workspaceId)],
            'opportunity_ids' => ['sometimes', 'array'],
            'opportunity_ids.*' => ['string', new ArrayExistsForWorkspace('opportunities', 'opportunity_ids', $workspaceId)],
        ];
    }
}
