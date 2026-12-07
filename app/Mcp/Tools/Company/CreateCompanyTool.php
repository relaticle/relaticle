<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Company;

use App\Actions\Company\CreateCompany;
use App\Concerns\OperatesOnCrmEntity;
use App\Enums\CrmEntity;
use App\Http\Resources\V1\CompanyResource;
use App\Mcp\Tools\BaseCreateTool;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;

#[Title('Create Company')]
#[Description('Add a company the team sells to or works with. Search first so you do not create a duplicate. Field codes and option labels differ per workspace, so call get-crm-schema-tool for companies before setting a custom attribute (custom field).')]
final class CreateCompanyTool extends BaseCreateTool
{
    use OperatesOnCrmEntity;

    protected function actionClass(): string
    {
        return CreateCompany::class;
    }

    protected function resourceClass(): string
    {
        return CompanyResource::class;
    }

    protected function entity(): CrmEntity
    {
        return CrmEntity::Company;
    }

    protected function entitySchema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()->description('The company name.')->required(),
            'account_owner_id' => $schema->string()->description('Workspace member ID responsible for this company. Use whoami to discover valid IDs.'),
        ];
    }

    protected function entityRules(User $user): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'account_owner_id' => ['sometimes', 'nullable', 'string', Rule::in($user->currentWorkspace->allUsers()->pluck('id')->all())],
        ];
    }
}
