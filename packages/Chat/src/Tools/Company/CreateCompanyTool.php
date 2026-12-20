<?php

declare(strict_types=1);

namespace Relaticle\Chat\Tools\Company;

use App\Actions\Company\CreateCompany;
use App\Concerns\OperatesOnCrmEntity;
use App\Enums\CrmEntity;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Relaticle\Chat\Support\WorkspaceMembersContext;
use Relaticle\Chat\Tools\BaseWriteCreateTool;

final class CreateCompanyTool extends BaseWriteCreateTool
{
    use OperatesOnCrmEntity;

    public function description(): string
    {
        return 'Propose creating a new company in the CRM. Returns a proposal for user approval.';
    }

    protected function actionClass(): string
    {
        return CreateCompany::class;
    }

    protected function entity(): CrmEntity
    {
        return CrmEntity::Company;
    }

    protected function entitySchema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()->description('The company name.')->required(),
            'account_owner_id' => $schema->string()->description(
                'OPTIONAL. The workspace member who owns this company (a user id from the'
                .' list workspace members tool, never a contact/person). Defaults to the current user.',
            ),
        ];
    }

    protected function validateRecord(array $record, User $user): ?string
    {
        return WorkspaceMembersContext::memberFieldError($user, 'account_owner_id', $record['account_owner_id'] ?? null);
    }

    protected function extractRecordData(array $record): array
    {
        /** @var User $user */
        $user = auth()->user();

        $ownerId = $record['account_owner_id'] ?? null;

        return [
            'name' => (string) ($record['name'] ?? ''),
            'account_owner_id' => is_string($ownerId) && $ownerId !== '' ? $ownerId : $user->getKey(),
        ];
    }

    protected function buildRecordDisplay(array $record): array
    {
        $name = (string) ($record['name'] ?? '');
        $fields = [['label' => __('Name'), 'value' => $name]];

        $ownerId = $record['account_owner_id'] ?? null;

        if (is_string($ownerId) && $ownerId !== '') {
            $fields[] = [
                'code' => 'account_owner_id',
                'label' => __('Account Owner'),
                'value' => WorkspaceMembersContext::nameOf($ownerId) ?? $ownerId,
            ];
        }

        return [
            'title' => $this->proposalEntity()->createTitle(),
            'summary' => $this->proposalEntity()->createSummary($name),
            'fields' => $fields,
        ];
    }
}
