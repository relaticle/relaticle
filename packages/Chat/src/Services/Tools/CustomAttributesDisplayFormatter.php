<?php

declare(strict_types=1);

namespace Relaticle\Chat\Services\Tools;

use App\Enums\CrmEntity;
use App\Enums\CustomAttributeType;
use App\Models\CustomAttribute;
use App\Models\User;
use App\Support\CustomAttributes\CanonicalValue;
use App\Support\CustomAttributes\RecordNameResolver as StoredRecordNames;
use App\Support\PlainText;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Number;
use Illuminate\Support\Str;
use Relaticle\Chat\Support\RecordNameResolver;
use Relaticle\CustomAttributes\Data\RecordLinkPayload;
use Relaticle\CustomAttributes\Enums\FieldDataType;
use Relaticle\CustomAttributes\Facades\CustomAttributesType;
use Relaticle\CustomAttributes\Models\CustomAttributeOption;
use Relaticle\CustomAttributes\Models\CustomAttributeRelationship;
use Relaticle\CustomAttributes\Models\CustomAttributeValue;
use Relaticle\CustomAttributes\Models\Scopes\TenantScope;
use Relaticle\CustomAttributes\Services\Relationships\LinkReader;

final readonly class CustomAttributesDisplayFormatter
{
    private const int LINK_CHIP_LIMIT = 10;

    /**
     * Build proposal-card rows for the chat UI from a validated custom_attributes
     * payload. Values are already in their canonical form (option IDs for
     * choice fields, ISO strings for dates).
     *
     * @param  array<string, mixed>  $cleanFields
     * @param  Collection<string, CustomAttribute>|null  $definitions
     * @return list<array{label: string, code: string, old?: string|null, new: string|null, type: string, values?: list<string>}>
     */
    public function format(User $user, string $entityType, array $cleanFields, ?Model $oldModel, ?Collection $definitions = null): array
    {
        if ($cleanFields === []) {
            return [];
        }

        $workspaceId = $user->currentWorkspace->getKey();
        $fields = $definitions ?? CustomAttribute::query()->withoutGlobalScope(TenantScope::class)
            ->where('tenant_id', $workspaceId)
            ->where('entity_type', $entityType)
            ->active()
            ->whereIn('code', array_keys($cleanFields))
            ->with('options')
            ->withRelationshipDefinition()
            ->get()
            ->keyBy('code');

        $timezone = $user->effectiveTimezone();
        $rows = [];
        foreach ($cleanFields as $code => $proposedValue) {
            $field = $fields->get($code);
            if (! $field instanceof CustomAttribute) {
                continue;
            }

            $newValue = $this->storedForm($field, $proposedValue);

            if ($this->isLinkField($field)) {
                $definition = $field->relationshipDefinition();

                if ($definition instanceof CustomAttributeRelationship) {
                    $rows[] = $this->linkRow($user, $field, $definition, (string) $code, $newValue, $oldModel);
                }

                continue;
            }

            $row = $this->valueRow($field, (string) $code, $newValue, $timezone);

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
     * @param  list<CustomAttribute>  $fields  already scoped to the record's tenant, with options loaded
     * @param  int  $valueLimit  characters kept per free-text value, after whitespace is squeezed onto one line
     * @return list<array{label: string, code: string, value: string, type: string, values?: list<string>, more?: string}>
     */
    public function formatStored(Model $model, array $fields, int $valueLimit, string $timezone): array
    {
        if ($fields === [] || ! $model->relationLoaded('customAttributeValues')) {
            return [];
        }

        /** @var Collection<int, CustomAttributeValue> $storedValues */
        $storedValues = $model->getRelation('customAttributeValues');
        $byFieldId = $storedValues->keyBy('custom_attribute_id');

        $rows = [];

        foreach ($fields as $field) {
            if ($this->isLinkField($field)) {
                $linkRow = $this->storedLinkRow($model, $field);

                if ($linkRow !== null) {
                    $rows[] = $linkRow;
                }

                continue;
            }

            $stored = $byFieldId->get($field->getKey());

            if (! $stored instanceof CustomAttributeValue) {
                continue;
            }

            $row = $this->storedValueRow($field, $stored, $valueLimit, $timezone);

            if ($row !== null) {
                $rows[] = $row;
            }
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
    private function storedValues(CustomAttribute $field, mixed $value, ?FieldDataType $dataType): ?array
    {
        if (CustomAttributeType::tryFrom($field->type)?->isLinkList()) {
            return is_array($value) ? $this->optionNames($field, $value) : null;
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

    /**
     * A link field's proposal row: the records it will point at, as chips, beside the
     * ones it points at now. A record proposed earlier in this turn resolves to its
     * proposed name, so the card never shows an approval the user was not told about.
     *
     * @return array{label: string, code: string, new: string|null, type: string, values: list<string>, old?: string|null, _oldValue?: mixed, _newValue?: mixed}
     */
    private function linkRow(User $user, CustomAttribute $field, CustomAttributeRelationship $definition, string $code, mixed $newValue, ?Model $oldModel): array
    {
        $newIds = RecordLinkPayload::fromValue($newValue)->ids;
        $names = $this->recordNames($user, $definition, $field, $newIds);

        $row = [
            'label' => $field->name,
            'code' => $code,
            'new' => $names === [] ? null : implode(', ', $names),
            'type' => 'badges',
            'values' => $names,
        ];

        if (! $oldModel instanceof Model) {
            return $row;
        }

        // The current edges, not a value row: a link field has none. This is the same
        // read the record page makes, so both sides of the diff agree.
        $oldIds = $this->currentLinkIds($oldModel, $field);
        $oldNames = $this->recordNames($user, $definition, $field, $oldIds);

        $row['old'] = $oldNames === [] ? null : implode(', ', $oldNames);
        $row['_oldValue'] = $oldIds;
        $row['_newValue'] = $newIds;

        return $row;
    }

    /**
     * @param  array<int, int|string>  $ids
     * @return list<string>
     */
    private function recordNames(User $user, CustomAttributeRelationship $definition, CustomAttribute $field, array $ids): array
    {
        $entityType = $definition->farEnd($field)->entityType;
        $modelClass = Relation::getMorphedModel($entityType);

        if ($modelClass === null || ! is_subclass_of($modelClass, Model::class)) {
            return [];
        }

        return resolve(RecordNameResolver::class)->labels(
            $ids,
            $modelClass,
            $user->currentWorkspace,
            CrmEntity::tryFrom($entityType)?->titleColumn() ?? 'name',
        );
    }

    /**
     * @return array<int, int|string>
     */
    private function currentLinkIds(Model $model, CustomAttribute $field): array
    {
        return resolve(LinkReader::class)->orderedIdsFor($model, $field);
    }

    /**
     * @param  list<Model>  $records
     * @param  list<CustomAttribute>  $fields
     */
    public function primeLinkNames(array $records, array $fields): void
    {
        $linkFields = array_filter($fields, static fn (CustomAttribute $field): bool => $field->targetEntityType() !== null);

        if ($records === [] || $linkFields === []) {
            return;
        }

        new EloquentCollection($records)->loadMissing(['outgoingLinks', 'incomingLinks']);

        $reader = resolve(LinkReader::class);
        $wanted = [];

        foreach ($linkFields as $field) {
            foreach ($records as $record) {
                $wanted[(string) $field->targetEntityType()][] = array_slice($reader->orderedIdsFor($record, $field), 0, self::LINK_CHIP_LIMIT);
            }
        }

        foreach ($wanted as $entityType => $ids) {
            resolve(StoredRecordNames::class)->resolve($entityType, array_merge(...$ids));
        }
    }

    /**
     * @return array{names: list<string>, more: string|null}
     */
    private function loadedLinkNames(Model $model, CustomAttribute $field): array
    {
        $entityType = $field->targetEntityType();

        if ($entityType === null || ! $model->relationLoaded('outgoingLinks') || ! $model->relationLoaded('incomingLinks')) {
            return ['names' => [], 'more' => null];
        }

        $ids = resolve(LinkReader::class)->orderedIdsFor($model, $field);

        $names = array_values(array_filter(
            array_column(resolve(StoredRecordNames::class)->resolve($entityType, array_slice($ids, 0, self::LINK_CHIP_LIMIT)), 'name'),
            static fn (?string $name): bool => $name !== null && $name !== '',
        ));

        $hidden = count($ids) - self::LINK_CHIP_LIMIT;

        return ['names' => $names, 'more' => $hidden > 0 ? Lang::string('+:count more', ['count' => $hidden]) : null];
    }

    private function isLinkField(CustomAttribute $field): bool
    {
        return $field->requiresRelationship();
    }

    private function renderValue(CustomAttribute $field, mixed $value, string $timezone): ?string
    {
        if (in_array($value, [null, '', []], true)) {
            return null;
        }

        if ($field->type === CustomAttributeType::RICH_EDITOR->value) {
            return PlainText::fromHtml((string) $value);
        }

        if ($field->type === CustomAttributeType::CURRENCY->value && is_numeric($value)) {
            return $this->renderCurrency($field, (float) $value);
        }

        $dataType = CustomAttributesType::getFieldType($field->type)?->dataType;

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

    private function renderCurrency(CustomAttribute $field, float $amount): string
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

    private function renderSingleChoice(CustomAttribute $field, mixed $value): ?string
    {
        $option = $field->options->firstWhere('id', (string) $value);

        return $option instanceof CustomAttributeOption ? $option->name : (string) $value;
    }

    private function renderMultiChoice(CustomAttribute $field, mixed $value): string
    {
        if (! is_array($value)) {
            return (string) $value;
        }

        return implode(', ', $this->optionNames($field, $value));
    }

    private function displayType(CustomAttribute $field, ?FieldDataType $dataType): string
    {
        if (CustomAttributeType::tryFrom($field->type)?->isLinkList()) {
            return 'link';
        }

        // Emails and phones are stored as a list but typed freely, so they read as text, not option chips.
        return match ($dataType) {
            FieldDataType::SINGLE_CHOICE, FieldDataType::MULTI_CHOICE => CustomAttributeType::tryFrom($field->type)?->isChoice() === false ? 'text' : 'badges',
            FieldDataType::BOOLEAN => 'boolean',
            default => 'text',
        };
    }

    /**
     * @param  array<array-key, mixed>  $ids
     * @return list<string>
     */
    private function optionNames(CustomAttribute $field, array $ids): array
    {
        $byId = $field->options->keyBy('id');

        return array_values(array_map(function (mixed $id) use ($byId): string {
            $option = $byId->get((string) $id);

            return $option instanceof CustomAttributeOption ? $option->name : (string) $id;
        }, $ids));
    }

    private function toDate(mixed $value): CarbonImmutable
    {
        return $value instanceof DateTimeInterface ? Date::instance($value) : Date::parse((string) $value);
    }

    private function storedForm(CustomAttribute $field, mixed $value): mixed
    {
        return in_array($field->type, [CustomAttributeType::LINK->value, CustomAttributeType::DOMAIN->value, CustomAttributeType::PHONE->value], true)
            ? $this->comparable($field, $value)
            : $value;
    }

    private function comparable(CustomAttribute $field, mixed $value): mixed
    {
        $dataType = CustomAttributesType::getFieldType($field->type)?->dataType;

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
     * Read the current value of a custom attribute on a model via the
     * directly-loaded customAttributeValues relation.
     *
     * Unwrapped through plainValue() for the same reason formatStored() is: a
     * Collection reaching renderValue() stringifies to its own JSON, which
     * would print `["01K4...","01K5..."]` on the OLD side of a multi-value diff
     * while the NEW side, fed a plain array from the payload, prints the option
     * names. Both sides of one card have to agree.
     */
    private function lookupCurrentValue(CustomAttribute $field, Model $model): mixed
    {
        if (! method_exists($model, 'customAttributeValues')) {
            return null;
        }

        $row = $model->loadMissing('customAttributeValues')
            ->getRelation('customAttributeValues')
            ->firstWhere('custom_attribute_id', $field->getKey());

        if (! $row instanceof CustomAttributeValue) {
            return null;
        }

        $column = CustomAttributeValue::getValueColumn($field->type);

        return $this->plainValue($row->{$column});
    }

    /**
     * The proposed value of one non-link field, rendered once for the card heading and,
     * where the field is option-backed, again as the list of labels the card draws.
     *
     * @return array{label: string, code: string, new: string|null, type: string, values?: list<string>}
     */
    private function valueRow(CustomAttribute $field, string $code, mixed $newValue, string $timezone): array
    {
        $dataType = CustomAttributesType::getFieldType($field->type)?->dataType;

        $row = [
            'label' => $field->name,
            'code' => $code,
            'new' => $this->renderValue($field, $newValue, $timezone),
            'type' => $this->displayType($field, $dataType),
        ];

        if ($dataType === FieldDataType::MULTI_CHOICE && is_array($newValue)) {
            $row['values'] = $this->optionNames($field, $newValue);
        }

        if ($dataType === FieldDataType::SINGLE_CHOICE) {
            $name = $this->renderSingleChoice($field, $newValue);
            $row['values'] = $name === null || $name === '' ? [] : [$name];
        }

        return $row;
    }

    /**
     * The records a link field holds, as the badges row a record card draws. Null when
     * the record links nothing: a display block is a summary, not a form.
     *
     * @return array{label: string, code: string, value: string, type: string, values: list<string>, more?: string}|null
     */
    private function storedLinkRow(Model $model, CustomAttribute $field): ?array
    {
        ['names' => $names, 'more' => $more] = $this->loadedLinkNames($model, $field);

        if ($names === []) {
            return null;
        }

        return [
            'label' => $field->name,
            'code' => $field->code,
            'value' => implode(', ', $names),
            'type' => 'badges',
            'values' => $more === null ? $names : [...$names, $more],
            ...($more === null ? [] : ['more' => $more]),
        ];
    }

    /**
     * One stored value, condensed to the width a card gives it. Null when the field
     * renders to nothing, which a summary leaves out rather than showing as blank.
     *
     * @return array{label: string, code: string, value: string, type: string, values?: list<string>}|null
     */
    private function storedValueRow(CustomAttribute $field, CustomAttributeValue $stored, int $valueLimit, string $timezone): ?array
    {
        $raw = $this->plainValue($stored->{CustomAttributeValue::getValueColumn($field->type)});
        $rendered = $this->renderValue($field, $raw, $timezone);

        if ($rendered === null) {
            return null;
        }

        $dataType = CustomAttributesType::getFieldType($field->type)?->dataType;
        $type = $this->displayType($field, $dataType);
        $value = $this->condense($rendered, $type === 'text' ? $valueLimit : null);

        if ($value === '') {
            return null;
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

        return $row;
    }
}
