<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Management\Schemas;

use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rules\Unique;
use Relaticle\CustomAttributes\CustomFields;
use Relaticle\CustomAttributes\CustomFieldsPlugin;
use Relaticle\CustomAttributes\Enums\CustomFieldsFeature;
use Relaticle\CustomAttributes\Facades\CustomFieldsType;
use Relaticle\CustomAttributes\Facades\Entities;
use Relaticle\CustomAttributes\FeatureSystem\FeatureManager;
use Relaticle\CustomAttributes\Filament\Management\Forms\Components\TypeField;
use Relaticle\CustomAttributes\Livewire\ManageFieldsTable;
use Relaticle\CustomAttributes\Models\CustomField;
use Relaticle\CustomAttributes\Services\TenantContextService;

final class FieldForm implements FormInterface
{
    /**
     * Disable field when editing a system-defined custom field.
     */
    private static function disabledForSystemFields(): Closure
    {
        return fn (?CustomField $record): bool => $record?->isSystemDefined() ?? false;
    }

    private static function optionColorsEnabled(mixed $toggle): bool
    {
        return FeatureManager::isEnabled(CustomFieldsFeature::FIELD_OPTION_COLORS) && (bool) $toggle;
    }

    /**
     * @return array<string, string>
     */
    private static function colorOptions(?string $state): array
    {
        $colors = CustomFieldsPlugin::get()->getOptionColors();

        // A color stored before the palette stays selectable until someone changes it.
        if (filled($state) && ! array_key_exists($state, $colors)) {
            $colors[$state] = $colors[strtolower($state)] ?? $state;
        }

        return Arr::map($colors, fn (string $label, string $hex): string => sprintf(
            '<span class="flex items-center gap-2"><span class="size-3 shrink-0 rounded-full" style="background-color: %s"></span>%s</span>',
            e($hex),
            e($label),
        ));
    }

    /**
     * Get type-specific settings schema components.
     *
     * @return array<int, Component>
     */
    private static function getTypeSettingsSchema(): array
    {
        $components = [];

        foreach (CustomFieldsType::toCollection() as $fieldTypeData) {
            if ($fieldTypeData->settingsSchema === null) {
                continue;
            }

            $schema = is_callable($fieldTypeData->settingsSchema)
                ? ($fieldTypeData->settingsSchema)()
                : $fieldTypeData->settingsSchema;

            foreach ($schema as $component) {
                $components[] = $component->visible(
                    fn (Get $get): bool => $get('type') === $fieldTypeData->key
                );
            }
        }

        return $components;
    }

    /**
     * @return array<int, Component>
     */
    public static function schema(): array
    {
        $optionsRepeater = Repeater::make('options')
            // The table matches cells to columns by position, so the optional color column comes last.
            ->table(fn (Get $get): array => array_filter([
                TableColumn::make(__('custom-fields::custom-fields.field.form.options.name'))->alignStart(),
                self::optionColorsEnabled($get('settings.enable_option_colors'))
                    ? TableColumn::make(__('custom-fields::custom-fields.field.form.options.color'))->alignStart()->width('160px')
                    : null,
            ]))
            ->schema([
                TextInput::make('name')
                    ->label(__('custom-fields::custom-fields.field.form.options.name'))
                    ->required()
                    ->maxLength(255)
                    ->validationMessages(['max' => __('custom-fields::custom-fields.field.form.options.too_long', ['max' => 255])])
                    ->rules([
                        fn (Get $get): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get): void {
                            if (blank($value)) {
                                return;
                            }

                            $hasDuplicate = collect($get('../../options') ?? [])
                                ->pluck('name')
                                ->filter()
                                ->map(fn (string $name): string => mb_strtolower($name))
                                ->duplicates()
                                ->contains(mb_strtolower($value));

                            if ($hasDuplicate) {
                                $fail(__('custom-fields::custom-fields.field.form.options.duplicate'));
                            }
                        },
                    ]),
                Select::make('settings.color')
                    ->label(__('custom-fields::custom-fields.field.form.options.color'))
                    ->options(fn (?string $state): array => self::colorOptions($state))
                    ->native(false)
                    ->allowHtml()
                    ->selectablePlaceholder(false)
                    ->visible(fn (Get $get): bool => self::optionColorsEnabled($get('../../settings.enable_option_colors'))),
            ])
            ->columnSpanFull()
            ->requiredUnless('type', function (callable $get) {
                $fieldType = $get('type');
                if (! $fieldType) {
                    return false;
                }

                return CustomFieldsType::toCollection()->acceptsArbitraryValues()->pluck('key')->toArray();
            })
            ->defaultItems(1)
            ->addActionLabel(
                __('custom-fields::custom-fields.field.form.options.add')
            )
            ->columnSpanFull()
            ->label(__('custom-fields::custom-fields.field.form.options.label'))
            ->visible(
                fn (Get $get): bool => ($fieldType = CustomFieldsType::getFieldType((string) $get('type'))) !== null
                    && $fieldType->dataType->isChoiceField()
                    && ! $fieldType->withoutUserOptions
                    && ! $fieldType->requiresLookupType
            )
            ->reorderable()
            ->reorderAction(fn (Action $action): Action => $action->icon('lucide-grip-vertical'))
            ->deleteAction(fn (Action $action): Action => $action
                ->color('gray')
                ->extraAttributes(['class' => 'hover:text-danger-600 dark:hover:text-danger-400'], merge: true));

        $generalSchema = [
            Grid::make(2)
                ->columnSpanFull()
                ->schema([
                    TypeField::make('type')
                        ->label(__('custom-fields::custom-fields.field.form.type'))
                        ->disabled(fn (?CustomField $record): bool => (bool) $record?->exists)
                        ->live()
                        ->afterStateHydrated(function (
                            Select $component,
                            mixed $state,
                            ?CustomField $record
                        ): void {
                            if (blank($state)) {
                                $component->state(
                                    $record->type ?? CustomFieldsType::toCollection()->selectable()->first()->key
                                );
                            }
                        })
                        ->required(),
                    TextInput::make('name')
                        ->label(__('custom-fields::custom-fields.field.form.name'))
                        ->required()
                        ->autofocus()
                        ->maxLength(50)
                        ->disabled(self::disabledForSystemFields())
                        ->unique(
                            table: CustomFields::customFieldModel(),
                            column: 'name',
                            ignoreRecord: true,
                            modifyRuleUsing: fn (Unique $rule, ?CustomField $record, ManageFieldsTable $livewire): Unique => $rule
                                ->where('entity_type', $record->entity_type ?? $livewire->entityType)
                                ->when(
                                    FeatureManager::isEnabled(CustomFieldsFeature::SYSTEM_MULTI_TENANCY),
                                    fn (Unique $rule) => $rule->where(
                                        config('custom-fields.database.column_names.tenant_foreign_key'),
                                        TenantContextService::getCurrentTenantId()
                                    )
                                )
                        ),
                ]),
            Grid::make(2)
                ->columnSpanFull()
                ->schema([
                    Toggle::make('settings.enable_option_colors')
                        ->inline()
                        ->live()
                        ->label(
                            __(
                                'custom-fields::custom-fields.field.form.enable_option_colors'
                            )
                        )
                        ->helperText(__('custom-fields::custom-fields.field.form.enable_option_colors_help'))
                        ->visible(
                            fn (
                                Get $get
                            ): bool => FeatureManager::isEnabled(CustomFieldsFeature::FIELD_OPTION_COLORS)
                                && CustomFieldsType::getFieldType((string) $get('type'))?->supportsOptionColors === true
                        ),
                    Toggle::make('settings.allow_multiple')
                        ->inline()
                        ->live()
                        ->label(__('custom-fields::custom-fields.field.form.allow_multiple'))
                        ->helperText(__('custom-fields::custom-fields.field.form.allow_multiple_help'))
                        ->visible(
                            fn (Get $get): bool => FeatureManager::isEnabled(CustomFieldsFeature::FIELD_MULTI_VALUE) &&
                                CustomFieldsType::getFieldType($get('type'))?->supportsMultiValue === true
                        )
                        ->afterStateUpdated(function (Set $set, bool $state): void {
                            if ($state) {
                                $set('settings.max_values', 2);
                            }
                        })
                        ->default(false),
                    TextInput::make('settings.max_values')
                        ->label(
                            __(
                                'custom-fields::custom-fields.field.form.max_values'
                            )
                        )
                        ->helperText(__('custom-fields::custom-fields.field.form.max_values_help'))
                        ->numeric()
                        ->minValue(1)
                        ->maxValue(20)
                        ->default(5)
                        ->visible(function (Get $get): bool {
                            $fieldType = CustomFieldsType::getFieldType($get('type'));

                            return FeatureManager::isEnabled(CustomFieldsFeature::FIELD_MULTI_VALUE) &&
                                $fieldType?->supportsMultiValue === true &&
                                $fieldType->requiresLookupType !== true &&
                                $get('settings.allow_multiple') === true;
                        }),
                    Toggle::make('settings.unique_per_entity_type')
                        ->inline()
                        ->label(
                            __(
                                'custom-fields::custom-fields.field.form.unique_per_entity_type'
                            )
                        )
                        ->helperText(__('custom-fields::custom-fields.field.form.unique_per_entity_type_help'))
                        ->visible(
                            fn (Get $get): bool => FeatureManager::isEnabled(CustomFieldsFeature::FIELD_UNIQUE_VALUE) &&
                                CustomFieldsType::getFieldType($get('type'))?->supportsUniqueConstraint === true
                        )
                        ->disabled(self::disabledForSystemFields())
                        ->default(false),
                ]),

            // Dynamic type-specific settings from field type definition
            ...self::getTypeSettingsSchema(),

        ];

        $generalSchema[] = Select::make('lookup_type')
            ->label(__('custom-fields::custom-fields.field.form.lookup_type.label'))
            ->visible(
                fn (Get $get): bool => $get('type') !== null
                    && CustomFieldsType::getFieldType($get('type'))?->requiresLookupType === true
            )
            ->disabled(fn (?CustomField $record): bool => (bool) $record?->exists)
            ->options(Entities::getLookupOptions())
            ->default((Entities::asLookupSources()->first()?->getAlias()) ?? '')
            ->required();

        $generalSchema[] = $optionsRepeater;

        return $generalSchema;
    }
}
