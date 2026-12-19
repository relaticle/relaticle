<?php

declare(strict_types=1);

namespace Relaticle\Chat\Tools\CustomAttribute;

use App\Models\CustomAttribute;
use App\Models\CustomAttributeOption;
use App\Models\User;
use App\Support\CustomAttributeSettingsSchema;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Relaticle\CustomAttributes\Enums\OptionCategory;
use Relaticle\CustomAttributes\Models\CustomAttributeRelationship;
use Relaticle\CustomAttributes\Models\Scopes\ActivableScope;
use Relaticle\CustomAttributes\Services\TenantContextService;

final class ListCustomAttributesTool implements Tool
{
    public function description(): string
    {
        return 'List the custom attribute definitions configured for this workspace, optionally filtered to one'
            .' entity type. Returns each field\'s entity_type, name, code, type, active status, whether it is'
            .' system-defined, its options (for choice-type fields; a status field\'s options carry their category in square brackets), and for a record or relationship field the record type it links to, how many records each side holds and the paired field on the other side. Use this to answer "what custom attributes'
            .' do I have" and to find a field\'s entity_type + code before proposing an update or an options change.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'entity_type' => $schema->string()
                ->description('Optional filter by entity: company, people, opportunity, task, or note.'),
        ];
    }

    public function handle(Request $request): string
    {
        /** @var User $user */
        $user = auth()->user();
        $workspaceId = $user->currentWorkspace->getKey();

        $entityType = isset($request['entity_type']) && is_string($request['entity_type']) && $request['entity_type'] !== ''
            ? $request['entity_type']
            : null;

        $previousTenantId = TenantContextService::explicitTenantId();
        TenantContextService::setTenantId($workspaceId);

        try {
            $fields = CustomAttribute::query()
                ->withoutGlobalScope(ActivableScope::class)
                ->where('tenant_id', $workspaceId)
                ->when($entityType !== null, fn (Builder $query) => $query->where('entity_type', $entityType))
                ->with(['options:id,custom_attribute_id,name,settings'])
                ->withRelationshipDefinition()
                ->orderBy('entity_type')
                ->orderBy('sort_order')
                ->get();

            $pairedNames = $this->pairedFieldNames($fields);

            $data = [];
            foreach ($fields as $field) {
                $data[] = array_filter([
                    'entity_type' => $field->entity_type,
                    'name' => $field->name,
                    'code' => $field->code,
                    'type' => $field->type,
                    'active' => (bool) $field->active,
                    'system_defined' => $field->isSystemDefined(),
                    'unique' => $field->settings->unique_per_entity_type,
                    'options' => $field->options
                        ->map(fn (CustomAttributeOption $option): string => $option->settings->category instanceof OptionCategory
                            ? "{$option->name} [{$option->settings->category->value}]"
                            : $option->name)
                        ->values()
                        ->all(),
                    'link' => $this->link($field, $pairedNames),
                    'settings' => CustomAttributeSettingsSchema::current($field),
                ], fn (mixed $value): bool => $value !== null);
            }
        } finally {
            TenantContextService::setTenantId($previousTenantId);
        }

        return (string) json_encode([
            'custom_attributes' => $data,
            'note' => 'System-defined fields keep their name and cannot be deactivated, but their options and settings can change and an inactive one can be reactivated. `unique` says whether the field rejects duplicate values, which is what an upsert matches on. `settings` holds each field\'s current values for exactly the settings it accepts. To update a field, its options or its settings, use its entity_type + code.',
        ], JSON_UNESCAPED_SLASHES);
    }

    /**
     * @param  Collection<int, CustomAttribute>  $fields
     * @return array<string, string>
     */
    private function pairedFieldNames(Collection $fields): array
    {
        $ids = $fields
            ->map(function (CustomAttribute $field): ?string {
                $definition = $field->relationshipDefinition();
                $id = $definition instanceof CustomAttributeRelationship ? $definition->farEnd($field)->fieldId : null;

                return $id === null || (string) $id === (string) $field->getKey() ? null : (string) $id;
            })
            ->filter()
            ->unique()
            ->values();

        if ($ids->isEmpty()) {
            return [];
        }

        return CustomAttribute::query()
            ->withoutGlobalScopes()
            ->whereKey($ids->all())
            ->pluck('name', 'id')
            ->mapWithKeys(fn (string $name, string|int $id): array => [(string) $id => $name])
            ->all();
    }

    /**
     * @param  array<string, string>  $pairedNames
     * @return array<string, mixed>|null
     */
    private function link(CustomAttribute $field, array $pairedNames): ?array
    {
        $definition = $field->relationshipDefinition();

        if (! $definition instanceof CustomAttributeRelationship) {
            return null;
        }

        $farEnd = $definition->farEnd($field);

        return [
            'links_to' => $farEnd->entityType,
            'cardinality' => $definition->orientCardinality($field, $definition->cardinality)->value,
            'symmetric' => $definition->is_symmetric,
            'paired_field' => $pairedNames[(string) $farEnd->fieldId] ?? null,
        ];
    }
}
