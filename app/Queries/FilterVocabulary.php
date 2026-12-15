<?php

declare(strict_types=1);

namespace App\Queries;

use App\Enums\CrmEntity;
use App\Enums\CustomAttributeType;
use App\Models\CustomAttribute;
use App\Models\CustomAttributeRelationship;
use App\Models\User;
use App\Support\CustomAttributes\CustomAttributeOptionMap;
use App\Support\CustomAttributes\WorkspaceCustomAttributes;

final readonly class FilterVocabulary
{
    public function __construct(
        private WorkspaceCustomAttributes $customAttributes,
        private CustomAttributeOptionMap $optionMap,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function for(User $user, CrmEntity $entity): array
    {
        $vocabulary = [];

        foreach (EntityFilters::definitions($entity) as $name => $definition) {
            $entry = ['type' => $definition->kind->value, 'operators' => $definition->operators()];

            if ($definition->related instanceof CrmEntity) {
                $entry['entity'] = $definition->related->value;
                $title = $definition->related->titleColumn();
                $entry['nested_example'] = [$title => EntityFilters::definitions($definition->related)[$title]->example()];
                $customAttributeExample = $this->firstCustomAttributeExample($user, $definition->related);

                if ($customAttributeExample !== null) {
                    $entry['nested_custom_attribute_example'] = $customAttributeExample;
                }
            }

            if ($definition->enumClass !== null) {
                $entry['values'] = $definition->enumValues();
            }

            if ($definition->operand() !== null) {
                $entry['operand'] = $definition->operand();
            }

            $entry['example'] = $definition->example();
            $vocabulary[$name] = $entry;
        }

        ['types' => $vocabulary['types'], 'fields' => $vocabulary['custom_attributes']] = $this->customAttributeEntries($user, $entity);

        return $vocabulary;
    }

    /**
     * @return array<string, array<string, mixed>>|null
     */
    public function firstCustomAttributeExample(User $user, CrmEntity $entity): ?array
    {
        ['types' => $types, 'fields' => $fields] = $this->customAttributeEntries($user, $entity);
        $code = array_key_first($fields);

        return $code === null
            ? null
            : ['custom_attributes' => [$code => $fields[$code]['example'] ?? $types[$fields[$code]['type']]['example']]];
    }

    /**
     * @return array{types: array<string, array<string, mixed>>, fields: array<string, array<string, mixed>>}
     */
    private function customAttributeEntries(User $user, CrmEntity $entity): array
    {
        /** @var array{types: array<string, array<string, mixed>>, fields: array<string, array<string, mixed>>} */
        return $this->customAttributes->remember(
            $user->currentWorkspace,
            "filter_vocabulary:{$entity->value}",
            fn (): array => $this->buildCustomAttributeEntries($user, $entity),
        );
    }

    /**
     * @return array{types: array<string, array<string, mixed>>, fields: array<string, array<string, mixed>>}
     */
    private function buildCustomAttributeEntries(User $user, CrmEntity $entity): array
    {
        $fields = $this->customAttributes->forEntity($user->currentWorkspace, $entity->value)->filter(CustomAttributeFilterSchema::isFilterable(...));
        $types = [];
        $entries = [];
        $fieldBound = [];

        foreach ($fields as $field) {
            $code = $field->code;
            $options = $this->optionMap->translates($field)
                ? array_values(array_map(strval(...), $field->options->pluck('name')->all()))
                : [];
            $entry = ['name' => $field->name, 'type' => $field->type];

            if ($options !== []) {
                $entry['options'] = $options;
            }

            if ($this->optionMap->translates($field) || $field->relationshipDefinition() instanceof CustomAttributeRelationship) {
                $fieldBound[$field->type] = true;
            }

            $entries[$code] = ['entry' => $entry, 'field' => $field, 'options' => $options];
            $types[$field->type] ??= $this->typeEntry($field);
        }

        foreach ($entries as $code => ['entry' => $entry, 'field' => $field, 'options' => $options]) {
            if (isset($fieldBound[$field->type])) {
                $entry['example'] = $this->example($field, $options);
            } else {
                $types[$field->type]['example'] ??= $this->example($field, []);
            }

            $entries[$code] = $entry;
        }

        return ['types' => $types, 'fields' => $entries];
    }

    /**
     * @return array<string, mixed>
     */
    private function typeEntry(CustomAttribute $field): array
    {
        $entry = ['operators' => CustomAttributeFilterSchema::operatorKeys($field->type)];
        $matching = CustomAttributeType::tryFrom($field->type)?->filterMatching();

        if ($matching !== null) {
            $entry['matching'] = $matching;
        }

        $partialMatching = CustomAttributeType::tryFrom($field->type)?->partialMatching();

        if ($partialMatching !== null) {
            $entry['partial_matching'] = $partialMatching;
        }

        if (isset(CustomAttributeFilterSchema::operatorsForType($field->type)['domain'])) {
            $entry['sub_fields'] = ['domain' => [
                'operators' => CustomAttributeFilterSchema::DOMAIN_OPERATORS,
                'matches' => CustomAttributeFilterSchema::DOMAIN_MEANING,
                'example' => CustomAttributeFilterSchema::DOMAIN_EXAMPLE,
            ]];
        }

        return $entry;
    }

    /**
     * @param  list<string>  $options
     * @return array<string, mixed>
     */
    private function example(CustomAttribute $field, array $options): array
    {
        $example = CustomAttributeType::tryFrom($field->type)?->filterExample() ?? [];

        if ($example !== [] && $this->optionMap->translates($field)) {
            $example = $options === [] ? [] : [array_key_first($example) => [$options[0]]];
        }

        return $example === [] ? ['$is_empty' => false] : $example;
    }
}
