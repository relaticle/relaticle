<?php

declare(strict_types=1);

namespace Relaticle\Chat\Services\Tools;

use App\Enums\CustomFieldType;
use App\Models\CustomField;
use App\Models\User;
use App\Support\CustomFields\CanonicalValue;
use App\Support\CustomFields\RecordNameResolver;
use App\Support\PlainText;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Number;
use Illuminate\Support\Str;
use Relaticle\CustomAttributes\Enums\FieldDataType;
use Relaticle\CustomAttributes\Facades\CustomFieldsType;
use Relaticle\CustomAttributes\Models\CustomFieldOption;
use Relaticle\CustomAttributes\Models\CustomFieldValue;
use Relaticle\CustomAttributes\Models\Scopes\TenantScope;

final readonly class CustomFieldsDisplayFormatter
{
    /**
     * Build proposal-card rows for the chat UI from a validated custom_fields
     * payload. Values are already in their canonical form (option IDs for
     * choice fields, ISO strings for dates).
     *
     * @param  array<string, mixed>  $cleanFields
     * @param  Collection<string, CustomField>|null  $definitions
     * @return list<array{label: string, code: string, old?: string|null, new: string|null, type: string, values?: list<string>}>
     */
    public function format(User $user, string $entityType, array $cleanFields, ?Model $oldModel, ?Collection $definitions = null): array
    {
        if ($cleanFields === []) {
            return [];
        }

        $workspaceId = $user->currentWorkspace->getKey();
        $fields = $definitions ?? CustomField::query()->withoutGlobalScope(TenantScope::class)
            ->where('tenant_id', $workspaceId)
            ->where('entity_type', $entityType)
            ->active()
            ->whereIn('code', array_keys($cleanFields))
            ->with('options')
            ->get()
            ->keyBy('code');

        $timezone = $user->effectiveTimezone();
        $rows = [];
        foreach ($cleanFields as $code => $proposedValue) {
            $field = $fields->get($code);
            if (! $field instanceof CustomField) {
                continue;
            }

            $newValue = $this->storedForm($field, $proposedValue);
            $dataType = CustomFieldsType::getFieldType($field->type)?->dataType;

            $row = [
                'label' => $field->name,
                'code' => (string) $code,
                'new' => $this->renderValue($field, $newValue, $timezone),
                'type' => $this->displayType($field, $dataType),
            ];

            if ($field->type === CustomFieldType::RECORD->value) {
                $row['values'] = $this->recordNames($field, $newValue);
            } elseif ($dataType === FieldDataType::MULTI_CHOICE && is_array($newValue)) {
                $row['values'] = $this->optionNames($field, $newValue);
            }

            if ($dataType === FieldDataType::SINGLE_CHOICE) {
                $name = $this->renderSingleChoice($field, $newValue);
                $row['values'] = $name === null || $name === '' ? [] : [$name];
            }

            if ($oldModel instanceof Model) {
                $oldValue = $this->lookupCurrentValue($field, $oldModel);
                $row['old'] = $oldValue !== null ? $this->renderValue($field, $oldValue, $timezone) : null;
                // Raw values ride along so the no-op check compares stored data,
                // not rendered labels (two options can share a label). The write
                // base strips them before the row is persisted or displayed.
                $row['_oldValue'] = $this->comparable($field, $oldValue);
                $row['_newValue'] = $this->comparable($field, $newValue);
            }

            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * Display rows for the values a record already has stored, one per given
     * field, in the order the fields are given. Fields the record holds no
     * value for are skipped: a display block is a summary, not a form.
     *
     * The sibling of format(): that one renders a *proposed* payload, this one
     * renders a *persisted* record, and both share the same value rendering so
     * a proposal card and a record card never disagree about a value.
     *
     * @param  list<CustomField>  $fields  already scoped to the record's tenant, with options loaded
     * @param  int  $valueLimit  characters kept per free-text value, after whitespace is squeezed onto one line
     * @return list<array{label: string, code: string, value: string, type: string, values?: list<string>}>
     */
    public function formatStored(Model $model, array $fields, int $valueLimit, string $timezone): array
    {
        if ($fields === [] || ! $model->relationLoaded('customFieldValues')) {
            return [];
        }

        /** @var Collection<int, CustomFieldValue> $storedValues */
        $storedValues = $model->getRelation('customFieldValues');
        $byFieldId = $storedValues->keyBy('custom_field_id');

        $rows = [];

        foreach ($fields as $field) {
            $stored = $byFieldId->get($field->getKey());

            if (! $stored instanceof CustomFieldValue) {
                continue;
            }

            $raw = $this->plainValue($stored->{CustomFieldValue::getValueColumn($field->type)});
            $rendered = $this->renderValue($field, $raw, $timezone);

            if ($rendered === null) {
                continue;
            }

            $dataType = CustomFieldsType::getFieldType($field->type)?->dataType;
            $type = $this->displayType($field, $dataType);
            $value = $this->condense($rendered, $type === 'text' ? $valueLimit : null);

            if ($value === '') {
                continue;
            }

            $row = [
                'label' => $field->name,
                'code' => $field->code,
                'value' => $value,
                'type' => $type,
            ];

            $values = $this->storedValues($field, $raw, $dataType);

            if ($values !== null) {
                $row['values'] = $values;
            }

            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * The chip/link list behind a typed value, mirroring what format() attaches
     * to a proposal row so a record card and a proposal card render the same
     * field the same way. Null means the type has no list and the joined
     * `value` string is the whole story.
     *
     * @return list<string>|null
     */
    private function storedValues(CustomField $field, mixed $value, ?FieldDataType $dataType): ?array
    {
        if (CustomFieldType::tryFrom($field->type)?->isLinkList()) {
            return is_array($value) ? $this->optionNames($field, $value) : null;
        }

        if ($field->type === CustomFieldType::RECORD->value) {
            return $this->recordNames($field, $value);
        }

        if ($dataType === FieldDataType::MULTI_CHOICE) {
            return is_array($value) ? $this->optionNames($field, $value) : null;
        }

        if ($dataType === FieldDataType::SINGLE_CHOICE) {
            $name = $this->renderSingleChoice($field, $value);

            return $name === null || $name === '' ? null : [$name];
        }

        return null;
    }

    /**
     * `json_value` is cast to a Collection, which every is_array() branch in
     * this class would miss and stringify into raw JSON. Every read of a stored
     * column goes through here: formatStored() for the record card, and
     * lookupCurrentValue() for the old side of a proposal diff.
     */
    private function plainValue(mixed $value): mixed
    {
        return $value instanceof Collection ? $value->all() : $value;
    }

    /**
     * A display block is a summary that the tool result carries forever, so a
     * stored value is always squeezed onto one line. The length cap is applied
     * to free text ONLY: that is the unbounded type (a rich-editor field holds
     * kilobytes of prose), while a capped URL is a broken href and a capped
     * option list is a chip cut in half.
     *
     * format() deliberately does neither: a proposal diff has to show exactly
     * what is about to be written.
     */
    private function condense(string $value, ?int $limit): string
    {
        $oneLine = Str::squish($value);

        return $limit === null ? $oneLine : Str::limit($oneLine, $limit);
    }

    private function renderValue(CustomField $field, mixed $value, string $timezone): ?string
    {
        if (in_array($value, [null, '', []], true)) {
            return null;
        }

        if ($field->type === CustomFieldType::RECORD->value) {
            return $this->renderRecords($field, $value);
        }

        if ($field->type === CustomFieldType::RICH_EDITOR->value) {
            return PlainText::fromHtml((string) $value);
        }

        if ($field->type === CustomFieldType::CURRENCY->value && is_numeric($value)) {
            return $this->renderCurrency($field, (float) $value);
        }

        $dataType = CustomFieldsType::getFieldType($field->type)?->dataType;

        return match ($dataType) {
            FieldDataType::SINGLE_CHOICE => $this->renderSingleChoice($field, $value),
            FieldDataType::MULTI_CHOICE => $this->renderMultiChoice($field, $value),
            FieldDataType::DATE => $this->toDate($value)->isoFormat('ll'),
            FieldDataType::DATE_TIME => $this->toDate($value)->setTimezone($timezone)->isoFormat('ll'),
            FieldDataType::TEXT => trim(strip_tags((string) $value)),
            FieldDataType::BOOLEAN => $value ? (string) __('Yes') : (string) __('No'),
            default => is_array($value) ? implode(', ', array_map(strval(...), $value)) : (string) $value,
        };
    }

    private function renderCurrency(CustomField $field, float $amount): string
    {
        $decimalPlaces = $field->getDecimalPlaces();
        $code = $field->getCurrencyCode();

        if ($field->getCurrencyDisplayType() === 'code') {
            $number = Number::format($amount, $decimalPlaces);

            return $number === false ? "{$code} {$amount}" : "{$code} {$number}";
        }

        $money = Number::currency($amount, $code, precision: $decimalPlaces);

        return $money === false ? "{$code} {$amount}" : $money;
    }

    private function renderSingleChoice(CustomField $field, mixed $value): ?string
    {
        $option = $field->options->firstWhere('id', (string) $value);

        return $option instanceof CustomFieldOption ? $option->name : (string) $value;
    }

    private function renderRecords(CustomField $field, mixed $value): string
    {
        return implode(', ', $this->recordNames($field, $value));
    }

    /** @return list<string> */
    private function recordNames(CustomField $field, mixed $value): array
    {
        return array_values(array_filter(array_column(
            resolve(RecordNameResolver::class)->resolve((string) $field->lookup_type, $value),
            'name',
        ), is_string(...)));
    }

    private function renderMultiChoice(CustomField $field, mixed $value): string
    {
        if (! is_array($value)) {
            return (string) $value;
        }

        return implode(', ', $this->optionNames($field, $value));
    }

    private function displayType(CustomField $field, ?FieldDataType $dataType): string
    {
        if (CustomFieldType::tryFrom($field->type)?->isLinkList()) {
            return 'link';
        }

        return match ($dataType) {
            FieldDataType::SINGLE_CHOICE, FieldDataType::MULTI_CHOICE => 'badges',
            FieldDataType::BOOLEAN => 'boolean',
            default => 'text',
        };
    }

    /**
     * @param  array<array-key, mixed>  $ids
     * @return list<string>
     */
    private function optionNames(CustomField $field, array $ids): array
    {
        $byId = $field->options->keyBy('id');

        return array_values(array_map(function (mixed $id) use ($byId): string {
            $option = $byId->get((string) $id);

            return $option instanceof CustomFieldOption ? $option->name : (string) $id;
        }, $ids));
    }

    private function toDate(mixed $value): CarbonImmutable
    {
        return $value instanceof DateTimeInterface ? Date::instance($value) : Date::parse((string) $value);
    }

    private function storedForm(CustomField $field, mixed $value): mixed
    {
        return in_array($field->type, [CustomFieldType::LINK->value, CustomFieldType::DOMAIN->value, CustomFieldType::PHONE->value], true)
            ? $this->comparable($field, $value)
            : $value;
    }

    private function comparable(CustomField $field, mixed $value): mixed
    {
        $dataType = CustomFieldsType::getFieldType($field->type)?->dataType;

        if (in_array($dataType, [FieldDataType::DATE, FieldDataType::DATE_TIME], true) && ($value instanceof DateTimeInterface || (is_string($value) && $value !== ''))) {
            $date = $this->toDate($value)->utc();

            return $dataType === FieldDataType::DATE ? $date->toDateString() : $date->toIso8601String();
        }

        return match (true) {
            is_string($value) => CanonicalValue::of($field, $value),
            is_array($value) => collect($value)
                ->map(fn (mixed $item): mixed => $this->comparable($field, $item))
                ->unique(strict: true)
                ->values()
                ->all(),
            default => $value,
        };
    }

    /**
     * Read the current value of a custom field on a model via the
     * directly-loaded customFieldValues relation.
     *
     * Unwrapped through plainValue() for the same reason formatStored() is: a
     * Collection reaching renderValue() stringifies to its own JSON, which
     * would print `["01K4...","01K5..."]` on the OLD side of a multi-value diff
     * while the NEW side, fed a plain array from the payload, prints the option
     * names. Both sides of one card have to agree.
     */
    private function lookupCurrentValue(CustomField $field, Model $model): mixed
    {
        if (! method_exists($model, 'customFieldValues')) {
            return null;
        }

        $row = $model->loadMissing('customFieldValues')
            ->getRelation('customFieldValues')
            ->firstWhere('custom_field_id', $field->getKey());

        if (! $row instanceof CustomFieldValue) {
            return null;
        }

        $column = CustomFieldValue::getValueColumn($field->type);

        return $this->plainValue($row->{$column});
    }
}
