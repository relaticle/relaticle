<?php

declare(strict_types=1);

namespace App\Actions\CustomAttributes;

use App\Enums\WorkspaceCapability;
use App\Models\CustomAttribute;
use App\Models\User;
use App\Support\CustomAttributeDefinitionValidator;
use Illuminate\Support\Facades\DB;
use Relaticle\CustomAttributes\Services\TenantContextService;

final readonly class DeleteCustomAttribute
{
    public function execute(User $user, CustomAttribute $field): void
    {
        abort_unless(
            $user->hasWorkspaceCapability($user->currentWorkspace?->getKey(), WorkspaceCapability::FieldsManage),
            403,
            'Only workspace owners and admins can manage custom attribute definitions.',
        );

        $workspaceId = $user->currentWorkspace->getKey();

        abort_unless((string) $field->tenant_id === (string) $workspaceId, 404);

        $previousTenantId = TenantContextService::explicitTenantId();
        TenantContextService::setTenantId($workspaceId);

        try {
            DB::transaction(function () use ($field): void {
                $field = CustomAttribute::query()->withoutGlobalScopes()->whereKey($field->getKey())->lockForUpdate()->sole();

                CustomAttributeDefinitionValidator::forDelete($field);

                // The package observer removes the field's options and stored values with it.
                $field->delete();
            });
        } finally {
            TenantContextService::setTenantId($previousTenantId);
        }
    }
}
