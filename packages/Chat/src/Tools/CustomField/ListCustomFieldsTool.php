<?php

declare(strict_types=1);

namespace Relaticle\Chat\Tools\CustomField;

use App\Models\CustomField;
use App\Models\User;
use App\Support\CustomFieldSettingsSchema;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\Builder;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Relaticle\CustomAttributes\Models\Scopes\CustomFieldsActivableScope;
use Relaticle\CustomAttributes\Services\TenantContextService;

final class ListCustomFieldsTool implements Tool
{
    public function description(): string
    {
        return 'List the custom attribute (custom field) definitions configured for this workspace, optionally filtered to one'
            .' entity type. Returns each field\'s entity_type, name, code, type, active status, whether it is'
            .' system-defined, and its options (for choice-type fields). Use this to answer "what custom attributes (custom fields)'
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

        $previousTenantId = TenantContextService::getCurrentTenantId();
        TenantContextService::setTenantId($workspaceId);

        try {
            $fields = CustomField::query()
                ->withoutGlobalScope(CustomFieldsActivableScope::class)
                ->where('tenant_id', $workspaceId)
                ->when($entityType !== null, fn (Builder $query) => $query->where('entity_type', $entityType))
                ->with(['options:id,custom_field_id,name'])
                ->orderBy('entity_type')
                ->orderBy('sort_order')
                ->get();

            $data = [];
            foreach ($fields as $field) {
                $data[] = [
                    'entity_type' => $field->entity_type,
                    'name' => $field->name,
                    'code' => $field->code,
                    'type' => $field->type,
                    'active' => (bool) $field->active,
                    'system_defined' => $field->isSystemDefined(),
                    'unique' => $field->settings->unique_per_entity_type,
                    'options' => $field->options->pluck('name')->values()->all(),
                    'settings' => CustomFieldSettingsSchema::current($field),
                ];
            }
        } finally {
            TenantContextService::setTenantId($previousTenantId);
        }

        return (string) json_encode([
            'custom_fields' => $data,
            'note' => 'System-defined fields keep their name and cannot be deactivated, but their options and settings can change and an inactive one can be reactivated. `unique` says whether the field rejects duplicate values, which is what an upsert matches on. `settings` holds each field\'s current values for exactly the settings it accepts. To update a field, its options or its settings, use its entity_type + code.',
        ], JSON_UNESCAPED_SLASHES);
    }
}
