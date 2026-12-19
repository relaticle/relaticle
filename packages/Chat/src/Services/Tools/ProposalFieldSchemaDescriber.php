<?php

declare(strict_types=1);

namespace Relaticle\Chat\Services\Tools;

use App\Enums\CustomAttributeType;
use App\Models\CustomAttribute;
use App\Models\User;
use Relaticle\Chat\Enums\ProposalEntity;
use Relaticle\Chat\Support\WorkspaceMembersContext;
use Relaticle\CustomAttributes\Enums\FieldDataType;
use Relaticle\CustomAttributes\Facades\CustomAttributesType;
use Relaticle\CustomAttributes\Models\CustomAttributeOption;
use Relaticle\CustomAttributes\Models\Scopes\TenantScope;

/**
 * Produces the structured, editable field schema for a single create-proposal
 * record (one entity, or one item of a batch). The frontend renders a per-type
 * editor from each entry; choice fields expose raw option IDs and the matching
 * options list so the edit PATCH can re-validate without a discovery round-trip.
 */
final readonly class ProposalFieldSchemaDescriber
{
    /**
     * @param  array<string, mixed>  $record  clean action_data record (single, or one batch item)
     * @return list<array{code: string, label: string, kind: string, value: mixed, options?: list<array{id: string, label: string}>, required: bool}>
     */
    public function describe(User $user, ProposalEntity $entity, array $record): array
    {
        return array_merge(
            $this->coreFields($user, $entity, $record),
            $this->customAttributes($user, $entity, $record),
        );
    }

    /**
     * @param  array<string, mixed>  $record
     * @return list<array{code: string, label: string, kind: string, value: mixed, options?: list<array{id: string, label: string}>, required: bool}>
     */
    private function coreFields(User $user, ProposalEntity $entity, array $record): array
    {
        $nameKey = $entity->titleKey();
        $nameLabel = $nameKey === 'title' ? __('Title') : __('Name');

        $fields = [
            [
                'code' => $nameKey,
                'label' => $nameLabel,
                'kind' => 'text',
                'value' => (string) ($record[$nameKey] ?? ''),
                'required' => true,
            ],
        ];

        if ($entity === ProposalEntity::Company) {
            $owner = $record['account_owner_id'] ?? null;

            $fields[] = [
                'code' => 'account_owner_id',
                'label' => __('Account Owner'),
                'kind' => 'select',
                'value' => $owner === null ? null : (string) $owner,
                'options' => array_map(
                    fn (array $member): array => ['id' => $member['id'], 'label' => $member['name']],
                    WorkspaceMembersContext::for($user),
                ),
                'required' => false,
            ];
        }

        return $fields;
    }

    /**
     * @param  array<string, mixed>  $record
     * @return list<array{code: string, label: string, kind: string, value: mixed, options?: list<array{id: string, label: string}>, required: bool}>
     */
    private function customAttributes(User $user, ProposalEntity $entity, array $record): array
    {
        $customAttributes = is_array($record['custom_attributes'] ?? null) ? $record['custom_attributes'] : [];

        $fields = CustomAttribute::query()
            ->withoutGlobalScope(TenantScope::class)
            ->where('tenant_id', $user->currentWorkspace->getKey())
            ->where('entity_type', $entity->value)
            ->active()
            ->orderBy('code')
            ->with(['options:id,custom_attribute_id,name'])
            ->get();

        $rows = [];

        foreach ($fields as $field) {
            $dataType = CustomAttributesType::getFieldType($field->type)?->dataType;

            if ($this->isDeferred($field, $dataType)) {
                continue;
            }

            $kind = $this->kindFor($field, $dataType);

            if ($kind === null) {
                continue;
            }

            $row = [
                'code' => $field->code,
                'label' => $field->name,
                'kind' => $kind,
                'value' => $customAttributes[$field->code] ?? null,
                'required' => false,
            ];

            if (in_array($kind, ['select', 'multiselect'], true)) {
                $row['options'] = array_values(array_map(
                    fn (CustomAttributeOption $option): array => [
                        'id' => (string) $option->id,
                        'label' => (string) $option->name,
                    ],
                    $field->options->all(),
                ));
            }

            $rows[] = $row;
        }

        return $rows;
    }

    private function isDeferred(CustomAttribute $field, ?FieldDataType $dataType): bool
    {
        return $field->type === CustomAttributeType::FILE_UPLOAD->value
            || $dataType === FieldDataType::FILE
            // Every field type that points at records, whether or not a definition was
            // ever created for this one: the picker behind it needs the record page.
            || CustomAttributesType::getFieldType($field->type)?->requiresRelationship === true;
    }

    private function kindFor(CustomAttribute $field, ?FieldDataType $dataType): ?string
    {
        if (CustomAttributeType::tryFrom($field->type)?->isLinkList()) {
            return 'link';
        }

        return match ($dataType) {
            FieldDataType::SINGLE_CHOICE => 'select',
            FieldDataType::MULTI_CHOICE => 'multiselect',
            FieldDataType::BOOLEAN => 'toggle',
            FieldDataType::DATE, FieldDataType::DATE_TIME => 'date',
            FieldDataType::NUMERIC, FieldDataType::FLOAT => 'number',
            FieldDataType::TEXT => 'textarea',
            FieldDataType::STRING => 'text',
            default => null,
        };
    }
}
