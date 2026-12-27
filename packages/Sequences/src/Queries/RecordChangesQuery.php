<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Queries;

use App\Enums\CustomAttributeType;
use App\Models\CustomAttribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Relaticle\CustomAttributes\Enums\FieldDataType;
use Relaticle\CustomAttributes\Facades\CustomAttributesType;
use Relaticle\CustomAttributes\Models\CustomAttributeValue;
use Relaticle\CustomAttributes\Models\Scopes\TenantScope;
use Relaticle\Sequences\Data\Step;

final readonly class RecordChangesQuery
{
    public function __construct(private VariableValuesQuery $values) {}

    /** @return Collection<string, CustomAttribute> */
    public function fields(string $workspaceId, string $entity): Collection
    {
        return CustomAttribute::query()->withoutGlobalScope(TenantScope::class)->where('tenant_id', $workspaceId)
            ->where('entity_type', $entity)->active()->with('options')->orderBy('sort_order')->orderBy('id')->get()
            ->filter(static function (CustomAttribute $field): bool {
                $type = CustomAttributesType::getFieldType($field->type);

                return $type !== null && $type->dataType !== FieldDataType::FILE && ! $field->requiresRelationship()
                    && ! $field->settings->encrypted && ! $field->settings->read_only;
            })->keyBy('code')->toBase();
    }

    /**
     * @param  list<Step>  $steps
     * @return array<string, array{value: mixed, text: ?string}>
     */
    public function snapshot(Model $record, array $steps, string $zone): array
    {
        $keys = array_merge(...array_map(static fn (Step $step): array => $step->entity === $record->getMorphClass() ? $step->changedFields() : [], $steps), ...[[]]);
        if ($keys === []) {
            return [];
        }
        $fields = $this->fields((string) $record->getAttribute('workspace_id'), $record->getMorphClass());
        $record->load('customAttributeValues');

        return array_map(fn (string $key): array => $this->held($record, $fields, $key, $zone), array_combine($keys, $keys));
    }

    /**
     * @param  array<string, array{value: mixed, text: ?string}>|null  $enrolled
     * @return array{fields: list<array{key: string, label: string, enrolled: ?array{value: mixed, text: ?string}, current: array{value: mixed, text: ?string}, proposed: array{value: mixed, text: ?string}, state: string}>, seen: string, missing: list<string>}
     */
    public function compare(Model $record, Step $step, ?array $enrolled, string $zone): array
    {
        $fields = $this->fields((string) $record->getAttribute('workspace_id'), $record->getMorphClass());
        $record->load('customAttributeValues');
        $rows = $missing = [];
        foreach ($step->changedFields() as $key) {
            $field = $key === 'name' ? null : $fields->get(Str::after($key, 'custom_attributes.'));
            if ($key !== 'name' && ! $field instanceof CustomAttribute) {
                $missing[] = $key;
            }
            $current = $this->held($record, $fields, $key, $zone);
            $proposed = $this->proposed($step, $field, $key, $zone);
            $was = $enrolled[$key] ?? null;
            $rows[] = [
                'key' => $key, 'label' => $key === 'name' ? (string) __('sequences::record.name') : ($field->name ?? Str::after($key, 'custom_attributes.')),
                'enrolled' => $was, 'current' => $current, 'proposed' => $proposed,
                'state' => match (true) {
                    $this->same($field, $current['value'], $proposed['value']) => 'same',
                    $was !== null && $this->same($field, $current['value'], $was['value'], unsetIsOff: true) => 'apply',
                    default => 'conflict',
                },
            ];
        }

        return ['fields' => $rows, 'seen' => hash('sha256', $step->id.json_encode(array_column(array_column($rows, 'current'), 'value'), JSON_THROW_ON_ERROR)), 'missing' => $missing];
    }

    /** @return array<string, array{label: string, input: string, options: array<array-key, string>}> */
    public function inputs(string $workspaceId, string $entity): array
    {
        $inputs = ['name' => ['label' => (string) __('sequences::record.name'), 'input' => 'text', 'options' => []]];
        foreach ($this->fields($workspaceId, $entity) as $code => $field) {
            $options = $field->options->pluck('name', 'id')->all();
            $inputs["custom_attributes.$code"] = ['label' => $field->name, 'options' => $options, 'input' => match (CustomAttributesType::getFieldType($field->type)?->dataType) {
                FieldDataType::SINGLE_CHOICE => 'select',
                FieldDataType::MULTI_CHOICE => $options === [] ? 'list' : 'multi',
                FieldDataType::BOOLEAN => 'boolean',
                FieldDataType::NUMERIC, FieldDataType::FLOAT => 'number',
                FieldDataType::DATE => 'date',
                FieldDataType::DATE_TIME => 'datetime',
                FieldDataType::TEXT => $field->type === CustomAttributeType::COLOR_PICKER->value ? 'color' : 'textarea',
                default => 'text',
            }];
            if ($inputs["custom_attributes.$code"]['input'] === 'boolean') {
                $inputs["custom_attributes.$code"]['options'] = [1 => (string) __('Yes'), 0 => (string) __('No')];
            }
        }

        return $inputs;
    }

    /** @return list<array{key: string, label: string, text: ?string, gone: bool}> */
    public function listed(string $workspaceId, Step $step, string $zone): array
    {
        $fields = $step->entity === null ? collect() : $this->fields($workspaceId, $step->entity);

        return array_map(function (string $key) use ($step, $fields, $zone): array {
            $field = $key === 'name' ? null : $fields->get(Str::after($key, 'custom_attributes.'));

            return [
                'key' => $key, 'label' => $key === 'name' ? (string) __('sequences::record.name') : ($field->name ?? Str::after($key, 'custom_attributes.')),
                'text' => $this->proposed($step, $field, $key, $zone)['text'], 'gone' => $key !== 'name' && ! $field instanceof CustomAttribute,
            ];
        }, $step->changedFields());
    }

    /**
     * @param  Collection<string, CustomAttribute>  $fields
     * @return array{value: mixed, text: ?string}
     */
    private function held(Model $record, Collection $fields, string $key, string $zone): array
    {
        if ($key === 'name') {
            $name = $record->getAttribute('name');

            return ['value' => $name, 'text' => $name];
        }
        $field = $fields->get(Str::after($key, 'custom_attributes.'));
        if (! $field instanceof CustomAttribute) {
            return ['value' => null, 'text' => null];
        }
        $raw = $record->getRelation('customAttributeValues')->firstWhere('custom_attribute_id', $field->id)
            ?->getAttribute(CustomAttributeValue::getValueColumn($field->type));
        $described = $this->values->described($field, $raw, $zone);

        return ['value' => $described['value'], 'text' => $described['text']];
    }

    /** @return array{value: mixed, text: ?string} */
    private function proposed(Step $step, ?CustomAttribute $field, string $key, string $zone): array
    {
        if ($key === 'name') {
            return ['value' => $step->changes['name'] ?? null, 'text' => $step->changes['name'] ?? null];
        }
        $raw = $step->changes['custom_attributes'][Str::after($key, 'custom_attributes.')] ?? null;
        if (! $field instanceof CustomAttribute) {
            return ['value' => $raw, 'text' => is_scalar($raw) ? (string) $raw : null];
        }
        $described = $this->values->described($field, $raw, $zone);

        return ['value' => $described['value'], 'text' => $described['text']];
    }

    // Text compares as text: "02134" is not 2134. A form saves a toggle nobody set as false, which is no edit.
    // Chosen options are a set. A typed list keeps its order: the first email is the primary one.
    private function same(?CustomAttribute $field, mixed $one, mixed $other, bool $unsetIsOff = false): bool
    {
        $fieldType = $field instanceof CustomAttribute ? CustomAttributesType::getFieldType($field->type) : null;
        $type = $fieldType?->dataType;
        $unordered = $type === FieldDataType::MULTI_CHOICE && ! $fieldType->acceptsArbitraryValues;
        $plain = static function (mixed $value) use (&$plain, $type, $unordered, $unsetIsOff): mixed {
            if (is_array($value) && $unordered) {
                $value = array_map(strval(...), array_filter($value, is_scalar(...)));
                sort($value);
            }

            return match (true) {
                is_array($value) => $value === [] ? null : array_map($plain, $value),
                is_int($value) || is_float($value) => (float) $value,
                $value === '' => null,
                $value === null && $unsetIsOff && $type === FieldDataType::BOOLEAN => false,
                default => $value,
            };
        };

        return json_encode($plain($one)) === json_encode($plain($other));
    }
}
