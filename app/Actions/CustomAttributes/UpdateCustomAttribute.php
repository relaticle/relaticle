<?php

declare(strict_types=1);

namespace App\Actions\CustomAttributes;

use App\Enums\WorkspaceCapability;
use App\Models\CustomAttribute;
use App\Models\User;
use App\Support\CustomAttributeDefinitionValidator;
use App\Support\CustomAttributeSettingsSchema;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Relaticle\CustomAttributes\Enums\RelationshipCardinality;
use Relaticle\CustomAttributes\Services\Relationships\UpdateRelationshipDefinition;
use Relaticle\CustomAttributes\Services\TenantContextService;

final readonly class UpdateCustomAttribute
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(User $user, CustomAttribute $field, array $data): CustomAttribute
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
            // Re-validated here, not just at proposal time: a rename approved after
            // someone else claimed the name must fail rather than write a duplicate.
            $attributes = CustomAttributeDefinitionValidator::forUpdate($user, $field, $data);

            if (array_key_exists('settings', $attributes)) {
                $attributes['settings'] = CustomAttributeSettingsSchema::apply($field, $attributes['settings']);
            }

            $relationship = Arr::pull($attributes, 'relationship');

            DB::transaction(function () use ($field, $attributes, $relationship): void {
                $field->update($attributes);

                if (is_array($relationship)) {
                    $this->resizeRelationship($field, $relationship);
                }
            });
        } finally {
            TenantContextService::setTenantId($previousTenantId);
        }

        return $field->refresh()->load('options');
    }

    /**
     * @param  array{cardinality?: ?string, allow_multiple?: ?bool, keep_first?: ?bool}  $relationship
     */
    private function resizeRelationship(CustomAttribute $field, array $relationship): void
    {
        $definition = $field->relationshipDefinitionOrFail();
        $current = $definition->orientCardinality($field, $definition->cardinality);
        $cardinality = match (true) {
            filled($relationship['cardinality'] ?? null) => RelationshipCardinality::from((string) $relationship['cardinality']),
            array_key_exists('allow_multiple', $relationship) => $current->fromSideHolds($relationship['allow_multiple'] === true),
            default => $current,
        };

        resolve(UpdateRelationshipDefinition::class)->execute(
            $definition,
            $definition->orientCardinality($field, $cardinality),
            keepFirst: ($relationship['keep_first'] ?? false) === true,
        );
    }
}
