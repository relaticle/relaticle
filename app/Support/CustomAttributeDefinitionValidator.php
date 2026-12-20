<?php

declare(strict_types=1);

namespace App\Support;

use App\Actions\CustomAttributes\CreateCustomAttribute;
use App\Enums\CrmEntity;
use App\Enums\OptionColor;
use App\Models\CustomAttribute;
use App\Models\CustomAttributeRelationship;
use App\Models\User;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;
use Illuminate\Validation\ValidationException;
use Relaticle\CustomAttributes\Data\FieldTypeData;
use Relaticle\CustomAttributes\Enums\OptionCategory;
use Relaticle\CustomAttributes\Enums\RelationshipCardinality;
use Relaticle\CustomAttributes\Facades\CustomAttributesType;
use Relaticle\CustomAttributes\Facades\Entities;
use Relaticle\CustomAttributes\Rules\RequiresCompletedOption;

/**
 * The single rule set for custom-attribute definitions written outside a Filament form.
 *
 * The management form enforces per-tenant, per-entity uniqueness on a field's name
 * and code (see the package's FieldForm); nothing enforced it on the chat/action
 * path, so an assistant could create a second "Age" on People that the UI forbids.
 * Both the proposal tools (pre-flight, so a doomed proposal is never shown) and the
 * actions (authoritative, so a proposal approved after the name was taken still
 * fails) validate through here, which keeps the two from drifting.
 *
 * Uniqueness runs on the query builder rather than Eloquent so deactivated fields
 * count as taken. The activable global scope would otherwise hide them and let a
 * duplicate through.
 */
final readonly class CustomAttributeDefinitionValidator
{
    public const int NAME_MAX_LENGTH = 50;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public static function forCreate(User $user, array $data, int $proposedAlongside = 0): array
    {
        $entityType = is_string($data['entity_type'] ?? null) ? $data['entity_type'] : '';
        $type = is_string($data['type'] ?? null) ? $data['type'] : '';
        $tenantId = $user->currentWorkspace->getKey();
        $maxOptions = self::maxOptions();
        $creatableTypes = self::creatableTypes();
        $lookupTypes = array_keys(Entities::getLookupOptions());
        $requiresLookupType = in_array($type, $creatableTypes, true) && CustomAttributesType::getFieldType($type)?->requiresRelationship === true;
        $carriesCategories = CustomAttributesType::getFieldType($type)?->carriesOptionCategories === true;
        $pairs = $requiresLookupType && CustomAttributesType::getFieldType($type)->supportsPairing;

        $validated = Validator::make(self::multiplicityAsRelationship(self::normalize($data), $type), [
            'entity_type' => ['required', Rule::in(CrmEntity::morphAliases()), self::withinFieldCap($tenantId, $entityType, $proposedAlongside)],
            'type' => ['required', Rule::in($creatableTypes)],
            'name' => ['required', 'string', 'max:'.self::NAME_MAX_LENGTH, self::uniqueNameIgnoringCase(
                $tenantId,
                $entityType,
                fn (): string => "A field named \":input\" already exists on {$entityType}. Field names must be unique per entity. Pick a different name, or update the existing field instead.",
            )],
            'code' => ['nullable', 'string', 'max:50', 'alpha_dash', self::uniqueDefinition('code', $tenantId, $entityType)],
            'lookup_type' => ['nullable', $requiresLookupType ? 'required' : 'prohibited', 'string', Rule::in($lookupTypes)],
            ...self::relationshipRules($requiresLookupType, $pairs, self::pairedNameIsFree($tenantId, $data)),
            'options' => ['nullable', self::optionsRule($type), 'array', "max:{$maxOptions}", new RequiresCompletedOption($type)],
            'options.*.name' => ['required', 'string', 'max:255', 'distinct:ignore_case'],
            'options.*.color' => ['nullable', 'string', Rule::enum(OptionColor::class)],
            'options.*.category' => [$carriesCategories ? 'nullable' : 'prohibited', Rule::enum(OptionCategory::class)],
            'settings' => ['nullable', 'array'],
        ], [
            'entity_type.in' => 'Invalid entity type ":input". Must be one of: '.implode(', ', CrmEntity::morphAliases()).'.',
            'type.in' => 'Field type ":input" cannot be created. Allowed types: '.implode(', ', $creatableTypes).'.',
            'name.required' => 'A field name is required.',
            'name.max' => 'Field names must be '.self::NAME_MAX_LENGTH.' characters or fewer.',
            'code.max' => 'Field codes must be 50 characters or fewer.',
            'code.alpha_dash' => 'Field codes may only contain letters, numbers, dashes, and underscores.',
            'code.unique' => "A field with code \":input\" already exists on {$entityType}. Omit the code to auto-generate a unique one, or pick a different code.",
            'lookup_type.required' => 'A record field needs lookup_type, the record type it links to: '.implode(', ', $lookupTypes).'.',
            'lookup_type.prohibited' => "Field type \"{$type}\" does not take a lookup_type. Only record fields link to another record type.",
            'lookup_type.in' => 'Invalid lookup_type ":input". Must be one of: '.implode(', ', $lookupTypes).'.',
            ...self::relationshipMessages($type),
            'options.required' => "Field type \"{$type}\" requires at least one option.",
            'options.prohibited' => "Field type \"{$type}\" does not support options.",
            'options.max' => "Too many options. At most {$maxOptions} per field.",
            'options.*.color.enum' => __('An option color must be one of the palette colors.'),
            'settings.array' => 'Pass `settings` as an object of setting names to values.',
        ] + self::optionNameMessages())->validate();

        $settings = $validated['settings'] ?? [];

        if ($settings !== []) {
            $validated['settings'] = self::validatedSettings(new CustomAttribute(['type' => $type, 'entity_type' => $entityType])->forceFill(['tenant_id' => $tenantId]), $settings);
        }

        return $validated;
    }

    /** @return list<string> */
    public static function creatableTypes(): array
    {
        return array_values(CustomAttributesType::toCollection()
            ->selectable()
            ->toBase()
            ->map(fn (FieldTypeData $type): string => $type->key)
            ->all());
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public static function forUpdate(User $user, CustomAttribute $field, array $data): array
    {
        $data = self::multiplicityAsRelationship(self::normalize($data), (string) $field->type);
        $entityType = (string) $field->entity_type;
        $settings = $data['settings'] ?? [];

        if ($field->isSystemDefined() && (array_key_exists('name', $data) || ($data['active'] ?? null) === false)) {
            throw ValidationException::withMessages([
                'name' => 'System-defined fields keep their name and cannot be deactivated. Their settings can change, and an inactive one can be reactivated.',
            ]);
        }

        if (! is_array($settings)) {
            throw ValidationException::withMessages(['settings' => 'Pass `settings` as an object of setting names to values.']);
        }

        if (! array_key_exists('name', $data) && ! array_key_exists('active', $data) && $settings === [] && ! array_key_exists('relationship', $data)) {
            throw ValidationException::withMessages(['name' => 'Provide at least one of: name, active, settings.']);
        }

        $settingRules = self::settingRules($field, $settings);
        $prefixedSettingRules = Arr::prependKeysWith($settingRules, 'settings.');

        $validated = Validator::make($data, [
            'name' => [
                'sometimes', 'string', 'max:'.self::NAME_MAX_LENGTH,
                self::uniqueNameIgnoringCase(
                    $user->currentWorkspace->getKey(),
                    $entityType,
                    fn (): string => "A field named \":input\" already exists on {$entityType}. Field names must be unique per entity. Pick a different name.",
                    $field->getKey(),
                ),
            ],
            'active' => ['sometimes', 'boolean'],
            'settings' => ['sometimes', 'array'],
            'relationship' => ['sometimes', $field->relationshipDefinition() instanceof CustomAttributeRelationship ? 'array' : 'prohibited'],
            'relationship.cardinality' => ['nullable', Rule::enum(RelationshipCardinality::class)],
            'relationship.allow_multiple' => ['nullable', 'boolean'],
            'relationship.keep_first' => ['nullable', 'boolean'],
            ...$prefixedSettingRules,
        ], [
            'name.max' => 'Field names must be '.self::NAME_MAX_LENGTH.' characters or fewer.',
            ...CustomAttributeSettingsSchema::messages(),
        ], array_combine(array_keys($prefixedSettingRules), array_keys($settingRules)))->validate();

        if (isset($validated['settings'])) {
            $validated['settings'] = CustomAttributeSettingsSchema::withImpliedChanges(
                $field,
                CustomAttributeSettingsSchema::cast($validated['settings'], $settingRules),
            );
        }

        return $validated;
    }

    /**
     * @param  array<string, mixed>  $settings
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    private static function validatedSettings(CustomAttribute $field, array $settings): array
    {
        $settingRules = self::settingRules($field, $settings);
        $prefixedSettingRules = Arr::prependKeysWith($settingRules, 'settings.');

        $validated = Validator::make(
            ['settings' => $settings],
            $prefixedSettingRules,
            CustomAttributeSettingsSchema::messages(),
            array_combine(array_keys($prefixedSettingRules), array_keys($settingRules)),
        )->validate();

        return CustomAttributeSettingsSchema::withImpliedChanges(
            $field,
            CustomAttributeSettingsSchema::cast($validated['settings'] ?? [], $settingRules),
        );
    }

    /**
     * @param  array<string, mixed>  $settings
     * @return array<string, array<int, mixed>>
     *
     * @throws ValidationException
     */
    private static function settingRules(CustomAttribute $field, array $settings): array
    {
        $settingRules = CustomAttributeSettingsSchema::rules($field, $settings);
        $allowedKeys = array_values(array_filter(array_keys($settingRules), static fn (string $key): bool => ! str_contains($key, '.')));
        $unsupported = array_diff(array_keys($settings), $allowedKeys);

        if ($unsupported !== []) {
            $accepted = match (true) {
                isset($settingRules['allow_multiple']) => sprintf('It accepts: %s. max_values only applies alongside allow_multiple set to true in the same call.', implode(', ', $allowedKeys)),
                default => sprintf('It accepts: %s.', implode(', ', $allowedKeys)),
            };

            throw ValidationException::withMessages([
                'settings' => sprintf('A %s field does not accept: %s. %s', $field->type, implode(', ', $unsupported), $accepted),
            ]);
        }

        return $settingRules;
    }

    /**
     * @throws ValidationException
     */
    public static function forDelete(CustomAttribute $field): void
    {
        if ($field->isSystemDefined()) {
            throw ValidationException::withMessages([
                'code' => "\"{$field->name}\" is a system-defined field and cannot be deleted.",
            ]);
        }

        if ($field->isActive() && $field->hasValues()) {
            throw ValidationException::withMessages([
                'code' => "\"{$field->name}\" is active and records still hold values for it. Deactivate the field first, then delete it.",
            ]);
        }
    }

    /**
     * @return array<string, string>
     */
    public static function optionNameMessages(): array
    {
        return [
            'options.*.name.required' => __('Option names cannot be empty.'),
            'options.*.name.distinct' => __('Duplicate option names are not allowed.'),
            'options.*.name.max' => __('Option names must be 255 characters or fewer.'),
        ];
    }

    /**
     * Uniqueness is scoped the same way the management form scopes it: per tenant,
     * per entity type.
     */
    private static function uniqueDefinition(string $column, int|string $tenantId, string $entityType): Unique
    {
        return Rule::unique(self::definitionsTable(), $column)->where(
            fn (Builder $query): Builder => $query
                ->where(self::tenantKey(), $tenantId)
                ->where('entity_type', $entityType),
        );
    }

    /**
     * Names compare case-insensitively, because "Age" and "age" are the same field
     * to a human and `distinct:ignore_case` already refuses them inside one payload.
     * Codes deliberately stay case-sensitive: they are slug-generated, and the DB's
     * own unique index on (code, entity_type, tenant_id) is case-sensitive too, so a
     * looser rule here would reject values the database would have accepted.
     *
     * @param  Closure(): string  $message  built lazily so ":input" stays out of it
     */
    private static function uniqueNameIgnoringCase(
        int|string $tenantId,
        string $entityType,
        Closure $message,
        int|string|null $ignoreId = null,
    ): Closure {
        return function (string $attribute, mixed $value, Closure $fail) use ($tenantId, $entityType, $message, $ignoreId): void {
            if (! is_string($value) || $value === '') {
                return;
            }

            $taken = DB::table(self::definitionsTable())
                ->where(self::tenantKey(), $tenantId)
                ->where('entity_type', $entityType)
                ->whereRaw('lower(name) = ?', [mb_strtolower($value)])
                ->when($ignoreId !== null, fn (Builder $query): Builder => $query->where('id', '!=', $ignoreId))
                ->exists();

            if ($taken) {
                $fail(str_replace(':input', $value, $message()));
            }
        };
    }

    private static function withinFieldCap(int|string $tenantId, string $entityType, int $proposedAlongside): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($tenantId, $entityType, $proposedAlongside): void {
            $max = self::maxFields();

            $existing = DB::table(self::definitionsTable())
                ->where(self::tenantKey(), $tenantId)
                ->where('entity_type', $entityType)
                ->count();

            if ($existing + $proposedAlongside >= $max) {
                $fail("Cannot create more than {$max} custom attributes for entity type \"{$entityType}\".");
            }
        };
    }

    /**
     * Trims the free-text attributes and reshapes options to a uniform
     * `[{name: string, category?: string}]` so the option rules apply whether the
     * caller sent objects or bare strings.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function normalize(array $data): array
    {
        foreach (['name', 'code'] as $attribute) {
            if (is_string($data[$attribute] ?? null)) {
                $data[$attribute] = trim($data[$attribute]);
            }
        }

        if (is_array($data['options'] ?? null)) {
            $data['options'] = array_values(array_map(
                static fn (mixed $option): array => [
                    'name' => trim(is_array($option) ? (string) ($option['name'] ?? '') : (string) $option),
                    ...(is_array($option) && filled($option['color'] ?? null) ? ['color' => $option['color']] : []),
                    ...(is_array($option) && filled($option['category'] ?? null) ? ['category' => $option['category']] : []),
                ],
                $data['options'],
            ));
        }

        return $data;
    }

    /** @return array<string, list<mixed>> */
    private static function relationshipRules(bool $linksRecords, bool $pairs, ?Closure $pairedNameIsFree = null): array
    {
        $paired = $pairs ? 'nullable' : 'prohibited';

        return [
            'relationship' => ['nullable', $linksRecords ? 'array' : 'prohibited'],
            'relationship.allow_multiple' => ['nullable', 'boolean'],
            'relationship.cardinality' => ['nullable', $paired, Rule::enum(RelationshipCardinality::class)],
            'relationship.is_symmetric' => ['nullable', $paired, 'boolean'],
            'relationship.paired_field_name' => ['nullable', $paired, 'string', 'max:'.self::NAME_MAX_LENGTH, ...($pairedNameIsFree instanceof Closure ? [$pairedNameIsFree] : [])],
        ];
    }

    /**
     * The paired attribute is created on the linked record type, so its name must be free there,
     * and on a link to the same record type it must differ from the attribute being created.
     *
     * @param  array<string, mixed>  $data
     */
    private static function pairedNameIsFree(int|string $tenantId, array $data): ?Closure
    {
        $target = is_string($data['lookup_type'] ?? null) ? $data['lookup_type'] : '';

        if ($target === '') {
            return null;
        }

        $unique = self::uniqueNameIgnoringCase(
            $tenantId,
            $target,
            fn (): string => "A field named \":input\" already exists on {$target}. Pick another relationship.paired_field_name.",
        );

        return function (string $attribute, mixed $value, Closure $fail) use ($unique, $data, $target): void {
            if (is_string($value) && $target === ($data['entity_type'] ?? null) && mb_strtolower(trim($value)) === mb_strtolower(trim((string) ($data['name'] ?? '')))) {
                $fail('relationship.paired_field_name must differ from the field name. To use one field both ways, set relationship.is_symmetric instead.');

                return;
            }

            $unique($attribute, $value, $fail);
        };
    }

    /** @return array<string, string> */
    private static function relationshipMessages(string $type): array
    {
        return [
            'relationship.prohibited' => "Field type \"{$type}\" does not take a relationship. Only record and relationship fields link to other records.",
            ...array_fill_keys(
                ['relationship.cardinality.prohibited', 'relationship.is_symmetric.prohibited', 'relationship.paired_field_name.prohibited'],
                'A record field links one way and takes only allow_multiple. Create a relationship field to set a cardinality or pair it with a field on the linked record.',
            ),
        ];
    }

    /**
     * A one-way record field keeps the allow_multiple setting name, but its cardinality holds the answer.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function multiplicityAsRelationship(array $data, string $type): array
    {
        $fieldType = CustomAttributesType::getFieldType($type);

        if ($fieldType?->requiresRelationship !== true || $fieldType->supportsPairing || ! is_array($data['settings'] ?? null) || ! array_key_exists('allow_multiple', $data['settings'])) {
            return $data;
        }

        $data['relationship'] = [
            ...is_array($data['relationship'] ?? null) ? $data['relationship'] : [],
            'allow_multiple' => Arr::pull($data['settings'], 'allow_multiple'),
        ];

        return $data;
    }

    private static function optionsRule(string $type): string
    {
        if (in_array($type, CreateCustomAttribute::CHOICE_TYPES, true)) {
            return 'required';
        }

        $fieldType = CustomAttributesType::getFieldType($type);

        return $fieldType?->dataType->isChoiceField() === true && ! $fieldType->withoutUserOptions && ! $fieldType->requiresRelationship
            ? 'nullable'
            : 'prohibited';
    }

    public static function maxFields(): int
    {
        return (int) config('chat.max_custom_attributes_per_entity', 50);
    }

    public static function maxOptions(): int
    {
        return (int) config('chat.max_field_options', 50);
    }

    private static function definitionsTable(): string
    {
        return (string) config('custom-attributes.database.table_names.custom_attributes');
    }

    private static function tenantKey(): string
    {
        return (string) config('custom-attributes.database.column_names.tenant_foreign_key');
    }
}
