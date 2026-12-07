<?php

declare(strict_types=1);

namespace App\Actions\CustomFields;

use App\Data\StageOptionSettings;
use App\Enums\WorkspaceCapability;
use App\Models\CustomField;
use App\Models\User;
use App\Support\CustomFieldDefinitionValidator;
use App\Support\CustomFieldSettingsSchema;
use Illuminate\Support\Facades\DB;
use Relaticle\CustomAttributes\Data\FieldSlotData;
use Relaticle\CustomAttributes\Data\RelationshipDefinitionData;
use Relaticle\CustomAttributes\Enums\OptionCategory;
use Relaticle\CustomAttributes\Enums\RelationshipCardinality;
use Relaticle\CustomAttributes\Models\Scopes\ActivableScope;
use Relaticle\CustomAttributes\Services\Relationships\CreateRelationshipDefinition;
use Relaticle\CustomAttributes\Services\TenantContextService;
use Relaticle\CustomAttributes\Support\CodeGenerator;

final readonly class CreateCustomField
{
    /** @var list<string> Types that require user-managed options. */
    public const array CHOICE_TYPES = [
        'select',
        'status',
        'multi-select',
        'radio',
        'checkbox-list',
        'toggle-buttons',
    ];

    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(User $user, array $data): CustomField
    {
        abort_unless(
            $user->hasWorkspaceCapability($user->currentWorkspace?->getKey(), WorkspaceCapability::FieldsManage),
            403,
            'Only workspace owners and admins can manage custom attribute definitions.',
        );

        $workspaceId = $user->currentWorkspace->getKey();
        $previousTenantId = TenantContextService::explicitTenantId();
        TenantContextService::setTenantId($workspaceId);

        try {
            // Re-validated here, not just at proposal time: a proposal approved after
            // someone else claimed the name must fail rather than write a duplicate.
            $validated = CustomFieldDefinitionValidator::forCreate($user, $data);

            /** @var list<array{name: string, color?: string, category?: string}> $options */
            $options = is_array($validated['options'] ?? null) ? $validated['options'] : [];
            $attributes = $this->attributes($workspaceId, $validated);

            $field = DB::transaction(function () use ($workspaceId, $attributes, $options, $validated): CustomField {
                $tenantKey = config('custom-fields.database.column_names.tenant_foreign_key');

                /** @var CustomField $created */
                $created = CustomField::query()->create([$tenantKey => $workspaceId, ...$attributes]);

                foreach ($options as $index => $option) {
                    $created->options()->create([
                        $tenantKey => $workspaceId,
                        'name' => $option['name'],
                        'sort_order' => $index,
                        'settings' => new StageOptionSettings(color: $option['color'] ?? null, category: OptionCategory::tryFrom($option['category'] ?? '')),
                    ]);
                }

                if (is_string($validated['lookup_type'] ?? null)) {
                    $this->linkToRecords($created, $validated['lookup_type'], $validated['relationship'] ?? []);
                }

                return $created;
            });
        } finally {
            TenantContextService::setTenantId($previousTenantId);
        }

        return $field->load('options');
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private function attributes(int|string $workspaceId, array $validated): array
    {
        $entityType = (string) $validated['entity_type'];
        $type = (string) $validated['type'];
        $name = (string) $validated['name'];
        $code = (string) ($validated['code'] ?? '');
        $settings = is_array($validated['settings'] ?? null) ? $validated['settings'] : [];

        return [
            'entity_type' => $entityType,
            'type' => $type,
            'name' => $name,
            'code' => $code !== '' ? $code : CodeGenerator::generateUniqueFieldCode($name, $entityType),
            'sort_order' => $this->nextSortOrder($workspaceId, $entityType),
            'active' => true,
            'system_defined' => false,
            'settings' => CustomFieldSettingsSchema::apply(
                new CustomField(['type' => $type]),
                CustomFieldSettingsSchema::withTypeDefaults($type, $settings),
            ),
        ];
    }

    /**
     * @param  array{allow_multiple?: ?bool, cardinality?: ?string, is_symmetric?: ?bool, paired_field_name?: ?string}  $relationship
     */
    private function linkToRecords(CustomField $field, string $targetEntityType, array $relationship): void
    {
        $isSymmetric = ($relationship['is_symmetric'] ?? false) === true && $field->entity_type === $targetEntityType;
        $pairedName = trim((string) ($relationship['paired_field_name'] ?? ''));

        resolve(CreateRelationshipDefinition::class)->execute(new RelationshipDefinitionData(
            code: CodeGenerator::generateUniqueRelationshipCode($field->code),
            fromEntityType: (string) $field->entity_type,
            toEntityType: $targetEntityType,
            cardinality: RelationshipCardinality::tryFrom((string) ($relationship['cardinality'] ?? ''))
                ?? RelationshipCardinality::ManyToOne->fromSideHolds(($relationship['allow_multiple'] ?? false) === true),
            isSymmetric: $isSymmetric,
            fromField: new FieldSlotData(name: $field->name, fieldId: $field->getKey()),
            toField: $isSymmetric || $pairedName === '' ? null : new FieldSlotData(name: $pairedName, type: (string) $field->type),
        ));
    }

    private function nextSortOrder(int|string $workspaceId, string $entityType): int
    {
        return (int) CustomField::query()
            ->withoutGlobalScope(ActivableScope::class)
            ->where('tenant_id', $workspaceId)
            ->where('entity_type', $entityType)
            ->max('sort_order') + 1;
    }
}
