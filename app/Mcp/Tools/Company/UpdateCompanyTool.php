<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Company;

use App\Actions\Company\UpdateCompany;
use App\Concerns\OperatesOnCrmEntity;
use App\Enums\CrmEntity;
use App\Http\Resources\V1\CompanyResource;
use App\Mcp\Tools\BaseUpdateTool;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;

#[Title('Update Company')]
#[Description('Change fields on one company. Only the fields you pass change, and a custom attribute set to null is cleared. Field codes and option labels differ per workspace, so call get-crm-schema-tool for companies before setting a custom attribute (custom field).')]
final class UpdateCompanyTool extends BaseUpdateTool
{
    use OperatesOnCrmEntity;

    protected function entity(): CrmEntity
    {
        return CrmEntity::Company;
    }

    protected function actionClass(): string
    {
        return UpdateCompany::class;
    }

    protected function resourceClass(): string
    {
        return CompanyResource::class;
    }

    protected function entitySchema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()->description('The company name.'),
            'account_owner_id' => $schema->string()->nullable()->description('Workspace member ID responsible for this company. Pass null to clear it. Use whoami to discover valid IDs.'),
        ];
    }

    protected function entityRules(User $user): array
    {
        return [
            'name' => ['sometimes', 'string', 'max:255'],
            'account_owner_id' => ['sometimes', 'nullable', 'string', Rule::in($user->currentWorkspace->allUsers()->pluck('id')->all())],
        ];
    }
}
