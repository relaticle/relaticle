<?php

declare(strict_types=1);

namespace App\Mcp\Schema;

use App\Enums\CrmEntity;
use App\Enums\CustomAttributes\TaskField;
use App\Enums\CustomAttributeType;
use App\Models\CustomAttribute;
use App\Models\CustomAttributeOption;
use App\Models\CustomAttributeRelationship;
use App\Models\User;
use App\Queries\CustomAttributeFilterSchema;
use App\Queries\EntityFilters;
use App\Queries\FilterVocabulary;
use App\Support\CustomAttributes\CustomAttributeOptionMap;
use App\Support\CustomAttributes\CustomAttributeSchemaCache;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use stdClass;

/**
 * The writable custom attributes of one entity, as the MCP schema publishes them.
 *
 * The read-path twin is {@see CustomAttributeFilterSchema}. Per-type wording lives on
 * {@see CustomAttributeType} so the chat tool schemas describe a field the same way.
 */
final readonly class CustomAttributeSchema
{
    private const string RICH_TEXT_READ_FORMAT = 'stored and returned as HTML';

    public function __construct(private FilterVocabulary $vocabulary) {}

    public static function usage(CrmEntity $entity): string
    {
        return implode(' ', [
            'Pass custom attribute values in the "custom_attributes" object using field codes as keys.',
            CustomAttributeOptionMap::choiceRule(),
            'Filter list tools with the "filter" param. Names, operands and options are listed in filterable_fields.',
            EntityFilters::CUSTOM_ATTRIBUTES_RULE,
            self::filterGuide('This schema'),
            EntityFilters::limits(),
            CustomAttributeFilterSchema::generalRules(),
            'Filter example: '.CustomAttributeFilterSchema::json(EntityFilters::example($entity)).'.',
        ]);
    }

    public static function filterGuide(string $source): string
    {
        return "Native fields and relations sit at the top level of filter. {$source} lists those codes with their type and options under filterable_fields.custom_attributes, and the operators, matching rule and example of each type under filterable_fields.types.";
    }

    public function fields(User $user, CrmEntity $entity): stdClass
    {
        $workspaceId = $user->currentWorkspace->getKey();
        $cacheKey = CustomAttributeSchemaCache::entitySchemaKey($workspaceId, $entity->value);

        return (object) Cache::remember($cacheKey, CustomAttributeSchemaCache::TTL, function () use ($workspaceId, $entity): array {
            $fields = CustomAttribute::query()
                ->withoutGlobalScopes()
                ->where('tenant_id', $workspaceId)
                ->where('entity_type', $entity->value)
                ->active()
                ->select('id', 'entity_type', 'code', 'name', 'type', 'settings')
                ->with(['options:id,custom_attribute_id,name,settings'])
                ->withRelationshipDefinition()
                ->get();

            return $this->format($fields);
        });
    }

    public function filterableFields(User $user, CrmEntity $entity): stdClass
    {
        $vocabulary = $this->vocabulary->for($user, $entity);
        $vocabulary['types'] = (object) $vocabulary['types'];
        $vocabulary['custom_attributes'] = (object) $vocabulary['custom_attributes'];

        return (object) $vocabulary;
    }

    /**
     * @param  Collection<int, CustomAttribute>  $fields
     * @return array<string, array<string, mixed>>
     */
    private function format(Collection $fields): array
    {
        $result = [];

        foreach ($fields as $field) {
            $type = CustomAttributeType::tryFrom($field->type);

            // A retired type keeps its stored rows but loses its case, so it has no
            // write vocabulary to publish. Skipping beats throwing the whole schema away.
            if (! $type instanceof CustomAttributeType) {
                continue;
            }

            $entry = [
                'name' => $field->name,
                'type' => $field->type,
                'required' => false,
            ];

            $definition = $field->relationshipDefinition();

            if ($definition instanceof CustomAttributeRelationship) {
                $result[$field->code] = [...$entry, ...$this->linkVocabulary($field, $definition)];

                continue;
            }

            $entry['input_format'] = $this->inputFormat($field, $type);
            $entry['example'] = $type->example();

            if ($type->isChoice() && $field->options->isNotEmpty()) {
                $entry['options'] = $field->options->map(fn (CustomAttributeOption $option): array => [
                    'id' => $option->id,
                    'label' => $option->name,
                    'category' => $option->settings->category?->value,
                ])->all();
            }

            $result[$field->code] = $entry;
        }

        return $result;
    }

    /** @return array<string, mixed> */
    private function linkVocabulary(CustomAttribute $field, CustomAttributeRelationship $definition): array
    {
        $farFieldId = $definition->farEnd($field)->fieldId;

        $farField = $farFieldId === null || (string) $farFieldId === (string) $field->getKey()
            ? null
            : CustomAttribute::query()->withoutGlobalScopes()->find($farFieldId);

        return [
            'input_format' => $field->allowsMultipleRecords()
                ? 'array of record IDs'
                : 'array holding at most one record ID',
            'example' => ['01JJXYZ123ABC456DEF789GHI'],
            'target_entity' => $definition->farEnd($field)->entityType,
            'multiple' => $field->allowsMultipleRecords(),
            'relationship' => [
                'code' => $definition->code,
                'cardinality' => $definition->cardinality->value,
                'symmetric' => $definition->is_symmetric,
                'from_entity' => $definition->from_entity_type,
                'to_entity' => $definition->to_entity_type,
                'other_end_field' => $farField?->code,
            ],
        ];
    }

    private function inputFormat(CustomAttribute $field, CustomAttributeType $type): string
    {
        $parts = [$type->inputFormat()];

        if ($type === CustomAttributeType::RICH_EDITOR) {
            $parts[] = self::RICH_TEXT_READ_FORMAT;
        }

        if ($field->holdsChecklists()) {
            $parts = [...$parts, TaskField::CHECKLIST_INPUT_FORMAT, TaskField::CHECKLIST_HTML_READ_FORMAT];
        }

        return implode('; ', $parts);
    }
}
