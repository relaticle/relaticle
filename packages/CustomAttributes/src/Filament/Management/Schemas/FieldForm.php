<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Management\Schemas;

use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Enums\Width;
use Illuminate\Support\Arr;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Unique;
use Relaticle\CustomAttributes\CustomAttributes;
use Relaticle\CustomAttributes\CustomAttributesPlugin;
use Relaticle\CustomAttributes\Data\CustomAttributeSettingsData;
use Relaticle\CustomAttributes\Enums\CustomAttributesFeature;
use Relaticle\CustomAttributes\Enums\LinkSide;
use Relaticle\CustomAttributes\Enums\OptionCategory;
use Relaticle\CustomAttributes\Enums\RelationshipCardinality;
use Relaticle\CustomAttributes\Facades\CustomAttributesType;
use Relaticle\CustomAttributes\Facades\Entities;
use Relaticle\CustomAttributes\FeatureSystem\FeatureManager;
use Relaticle\CustomAttributes\Filament\Management\Forms\Components\RelationshipConfigurator;
use Relaticle\CustomAttributes\Filament\Management\Forms\Components\TypeField;
use Relaticle\CustomAttributes\Livewire\ManageFieldsTable;
use Relaticle\CustomAttributes\Models\CustomAttribute;
use Relaticle\CustomAttributes\Models\CustomAttributeRelationship;
use Relaticle\CustomAttributes\Rules\RequiresCompletedOption;
use Relaticle\CustomAttributes\Services\TenantContextService;

final class FieldForm implements FormInterface
{
    private const string UNCATEGORIZED = 'uncategorized';

    /**
     * Disable field when editing a system-defined custom attribute.
     */
    private static function disabledForSystemFields(): Closure
    {
        return fn (?CustomAttribute $record): bool => $record?->isSystemDefined() ?? false;
    }

    private static function optionColorsEnabled(mixed $toggle): bool
    {
        return FeatureManager::isEnabled(CustomAttributesFeature::FIELD_OPTION_COLORS) && (bool) $toggle;
    }

    /**
     * @return array<string, string>
     */
    private static function colorOptions(?string $state): array
    {
        $colors = CustomAttributesPlugin::get()->getOptionColors();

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

    private static function recordConfiguration(): Group
    {
        return Group::make()
            ->columnSpanFull()
            ->schema([
                self::oneWayConfiguration(),
                self::pairedConfiguration(),
            ]);
    }

    /**
     * The record type's configuration: the entity it links to, locked once the field exists,
     * and whether it holds more than one record.
     */
    private static function oneWayConfiguration(): Fieldset
    {
        return Fieldset::make(__('custom-attributes::custom-attributes.field.form.record.label'))
            ->columns(2)
            ->columnSpanFull()
            ->visible(fn (Get $get): bool => self::isOneWayRecordField($get('type')))
            ->schema([
                self::targetEntitySelect(),
                Toggle::make('relationship.allow_multiple')
                    ->inline()
                    ->live()
                    ->label(__('custom-attributes::custom-attributes.field.form.allow_multiple'))
                    ->helperText(__('custom-attributes::custom-attributes.field.form.allow_multiple_help'))
                    ->default(false),
                // The toggle answers for this field's own end, so the other end keeps what it holds.
                self::keepFirstConfirmation(function (Get $get, ?CustomAttribute $record): ?RelationshipCardinality {
                    $definition = $record?->relationshipDefinition();

                    if (! $record instanceof CustomAttribute || ! $definition instanceof CustomAttributeRelationship) {
                        return null;
                    }

                    return $definition->orientCardinality($record, $definition->cardinality)
                        ->fromSideHolds($get('relationship.allow_multiple') === true);
                }),
            ]);
    }

    private static function pairedConfiguration(): RelationshipConfigurator
    {
        return RelationshipConfigurator::make()
            ->visible(fn (Get $get): bool => self::isPairedField($get('type')))
            ->schema([
                self::targetEntitySelect()->hiddenLabel(),
                Select::make('relationship.cardinality')
                    ->label(__('custom-attributes::custom-attributes.field.form.record.cardinality'))
                    ->options(fn (Get $get): array => self::cardinalityOptions($get('relationship.is_symmetric') === true))
                    ->default(RelationshipCardinality::ManyToOne->value)
                    ->required()
                    ->live(),
                Toggle::make('relationship.is_symmetric')
                    ->inline()
                    ->live()
                    ->label(__('custom-attributes::custom-attributes.field.form.record.is_symmetric'))
                    ->helperText(__('custom-attributes::custom-attributes.field.form.record.is_symmetric_help'))
                    ->visible(fn (Get $get, ?CustomAttribute $record): bool => $record?->exists !== true
                        && self::endsMatch($get('entity_type'), $get('relationship.target_entity_type')))
                    ->default(false),
                TextInput::make('relationship.paired_field_name')
                    ->label(fn (Get $get): string => __('custom-attributes::custom-attributes.field.form.record.name_on', [
                        'records' => self::sentenceLabel($get('relationship.target_entity_type')),
                    ]))
                    ->helperText(fn (Get $get, ?CustomAttribute $record): string => __(
                        'custom-attributes::custom-attributes.field.form.record.'.($record?->exists === true ? 'paired_field_name_saved_help' : 'paired_field_name_help'),
                        ['sources' => self::sentenceLabel($get('entity_type')), 'targets' => self::sentenceLabel($get('relationship.target_entity_type'))],
                    ))
                    // A suggestion, never a value: filling it would pair every field unasked.
                    ->placeholder(fn (Get $get): ?string => self::pairedFieldNameSuggestion($get('entity_type')))
                    ->maxLength(50)
                    ->live(onBlur: true)
                    ->disabled(fn (?CustomAttribute $record): bool => (bool) $record?->exists)
                    ->visible(fn (Get $get, ?CustomAttribute $record): bool => $record?->exists === true
                        ? filled($get('relationship.paired_field_name'))
                        : $get('relationship.is_symmetric') !== true),
                self::keepFirstConfirmation(fn (Get $get, ?CustomAttribute $record): ?RelationshipCardinality => RelationshipCardinality::tryFrom((string) $get('relationship.cardinality'))),
            ]);
    }

    private static function targetEntitySelect(): Select
    {
        return Select::make('relationship.target_entity_type')
            ->label(__('custom-attributes::custom-attributes.field.form.record.target'))
            ->helperText(__('custom-attributes::custom-attributes.field.form.record.target_help'))
            ->options(Entities::getLookupOptions())
            ->default((Entities::asLookupSources()->first()?->getAlias()) ?? '')
            ->disabled(fn (?CustomAttribute $record): bool => (bool) $record?->exists)
            ->required()
            ->live();
    }

    /**
     * Narrowing a field that holds many records closes the links that no longer fit, so it is
     * confirmed before the save.
     *
     * @param  Closure(Get, ?CustomAttribute): ?RelationshipCardinality  $cardinality
     */
    private static function keepFirstConfirmation(Closure $cardinality): Checkbox
    {
        return Checkbox::make('relationship.keep_first')
            ->label(__('custom-attributes::custom-attributes.field.form.record.keep_first'))
            ->helperText(__('custom-attributes::custom-attributes.field.form.record.keep_first_help'))
            ->columnSpanFull()
            ->accepted()
            ->default(false)
            ->visible(fn (Get $get, ?CustomAttribute $record): bool => self::narrowsCardinality($record, $cardinality($get, $record)));
    }

    private static function sentenceLabel(mixed $entityType): string
    {
        return is_string($entityType) && $entityType !== ''
            ? Entities::getEntity($entityType)?->getSentenceLabel(plural: true) ?? ''
            : '';
    }

    private static function pairedFieldNameSuggestion(mixed $entityType): ?string
    {
        if (! is_string($entityType) || $entityType === '') {
            return null;
        }

        return Entities::getEntity($entityType)?->getLabelPlural();
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function relationshipState(CustomAttribute $field): ?array
    {
        $definition = $field->relationshipDefinition();

        if (! $definition instanceof CustomAttributeRelationship) {
            return null;
        }

        $partner = match (true) {
            $definition->is_symmetric => null,
            $definition->nearEnd($field)->side === LinkSide::From => $definition->toField,
            default => $definition->fromField,
        };

        return [
            'target_entity_type' => $field->targetEntityType(),
            'cardinality' => $definition->orientCardinality($field, $definition->cardinality)->value,
            'allow_multiple' => $field->allowsMultipleRecords(),
            'is_symmetric' => $definition->is_symmetric,
            'paired_field_name' => $partner?->name,
        ];
    }

    private static function isOneWayRecordField(mixed $type): bool
    {
        $fieldType = is_string($type) && $type !== '' ? CustomAttributesType::getFieldType($type) : null;

        return $fieldType?->requiresRelationship === true && ! $fieldType->supportsPairing;
    }

    private static function isPairedField(mixed $type): bool
    {
        return is_string($type) && $type !== '' && CustomAttributesType::getFieldType($type)?->supportsPairing === true;
    }

    private static function showsOptionCategories(mixed $type): bool
    {
        return is_string($type) && $type !== '' && CustomAttributesType::getFieldType($type)?->carriesOptionCategories === true;
    }

    /**
     * A symmetric relationship reads one field from both ends, so only a cardinality that
     * constrains both ends alike can describe it.
     *
     * @return array<string, string>
     */
    private static function cardinalityOptions(bool $isSymmetric): array
    {
        $cases = $isSymmetric
            ? [RelationshipCardinality::OneToOne, RelationshipCardinality::ManyToMany]
            : RelationshipCardinality::cases();

        $options = [];

        foreach ($cases as $case) {
            $options[$case->value] = $case->getLabel();
        }

        return $options;
    }

    private static function endsMatch(mixed $entityType, mixed $targetEntityType): bool
    {
        if (! is_string($entityType) || ! is_string($targetEntityType) || $entityType === '' || $targetEntityType === '') {
            return false;
        }

        $alias = Entities::getEntity($entityType)?->getAlias();

        return $alias !== null && $alias === Entities::getEntity($targetEntityType)?->getAlias();
    }

    private static function narrowsCardinality(?CustomAttribute $record, ?RelationshipCardinality $target): bool
    {
        if (! $record instanceof CustomAttribute || ! $record->exists || ! $target instanceof RelationshipCardinality) {
            return false;
        }

        $definition = $record->relationshipDefinition();

        if (! $definition instanceof CustomAttributeRelationship) {
            return false;
        }

        return $definition->orientCardinality($record, $definition->cardinality)->narrows($target);
    }

    /**
     * Get type-specific settings schema components.
     *
     * @return array<int, Component>
     */
    private static function getTypeSettingsSchema(): array
    {
        $components = [];

        foreach (CustomAttributesType::toCollection() as $fieldTypeData) {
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
    private static function optionFields(string $root = '../../'): array
    {
        return [
            TextInput::make('name')
                ->label(__('custom-attributes::custom-attributes.field.form.options.name'))
                ->required()
                ->maxLength(255)
                ->validationMessages(['max' => __('custom-attributes::custom-attributes.field.form.options.too_long', ['max' => 255])])
                ->rules([
                    fn (Get $get): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get, $root): void {
                        if (blank($value)) {
                            return;
                        }

                        $hasDuplicate = collect(self::allOptionItems($get, $root))
                            ->pluck('name')
                            ->filter()
                            ->map(fn (string $name): string => mb_strtolower($name))
                            ->duplicates()
                            ->contains(mb_strtolower($value));

                        if ($hasDuplicate) {
                            $fail(__('custom-attributes::custom-attributes.field.form.options.duplicate'));
                        }
                    },
                ]),
            Select::make('settings.color')
                ->label(__('custom-attributes::custom-attributes.field.form.options.color'))
                ->options(fn (?string $state): array => self::colorOptions($state))
                ->placeholder(__('custom-attributes::custom-attributes.field.form.options.color_placeholder'))
                ->native(false)
                ->allowHtml()
                ->wrapOptionLabels(false)
                ->selectablePlaceholder(false)
                ->visible(fn (Get $get): bool => self::optionColorsEnabled($get($root.'settings.enable_option_colors'))),
        ];
    }

    /**
     * The options the form shows: the status sections for a status field, the flat list
     * otherwise. The form holds both, so reading both would count every name twice.
     *
     * @return list<array<string, mixed>>
     */
    private static function allOptionItems(Get $get, string $root): array
    {
        if (! self::showsOptionCategories($get($root.'type'))) {
            return array_values(is_array($options = $get($root.'options')) ? $options : []);
        }

        $items = [];

        foreach (is_array($sections = $get($root.'option_sections')) ? $sections : [] as $section) {
            array_push($items, ...array_values(is_array($section) ? $section : []));
        }

        return $items;
    }

    /**
     * A status field's options sit in one list per category, so where an option is added
     * decides what it means. Options saved before categories existed wait in their own list.
     */
    private static function optionSections(): Group
    {
        $sections = array_map(self::optionSection(...), [...OptionCategory::cases(), null]);

        return Group::make($sections)
            ->columnSpanFull()
            ->visible(fn (Get $get): bool => self::showsOptionCategories($get('type')));
    }

    private static function optionSection(?OptionCategory $category): Repeater
    {
        $key = $category->value ?? self::UNCATEGORIZED;

        return Repeater::make('option_sections.'.$key)
            ->label(new HtmlString(sprintf(
                '<span class="inline-flex flex-wrap items-center gap-x-1.5">%s%s<span class="font-normal text-gray-500 dark:text-gray-400">%s</span></span>',
                svg($category?->getIcon() ?? 'lucide-circle-help', 'size-4 shrink-0 text-gray-400 dark:text-gray-500')->toHtml(),
                e($category?->getLabel() ?? __('custom-attributes::custom-attributes.field.form.options.category_placeholder')),
                e($category?->getDescription() ?? __('custom-attributes::custom-attributes.field.form.options.uncategorized_hint')),
            )))
            ->table(fn (Get $get): array => array_filter([
                TableColumn::make(__('custom-attributes::custom-attributes.field.form.options.name'))->alignStart(),
                self::optionColorsEnabled($get('settings.enable_option_colors'))
                    ? TableColumn::make(__('custom-attributes::custom-attributes.field.form.options.color'))->alignStart()->width('160px')
                    : null,
            ]))
            ->schema(self::optionFields('../../../'))
            ->default($category instanceof OptionCategory && $category !== OptionCategory::Cancelled
                ? [['name' => __('custom-attributes::custom-attributes.field.form.options.defaults.'.$key)]]
                : [])
            ->rules($category === OptionCategory::Completed ? [
                fn (Get $get, ?CustomAttribute $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get, $record): void {
                    $options = array_map(fn (): array => ['category' => OptionCategory::Completed->value], is_array($value) ? $value : []);

                    new RequiresCompletedOption((string) $get('type'), $record)->validate($attribute, $options, $fail);
                },
            ] : [])
            ->visible(fn (Get $get): bool => $category instanceof OptionCategory || filled($get('option_sections.'.self::UNCATEGORIZED)))
            ->addable($category instanceof OptionCategory)
            ->addActionLabel(__('custom-attributes::custom-attributes.field.form.options.add'))
            ->addActionAlignment('start')
            ->reorderable()
            ->reorderAction(fn (Action $action): Action => $action->icon('lucide-grip-vertical'))
            ->extraItemActions([self::moveOptionAction($category)])
            ->deleteAction(fn (Action $action): Action => $action
                ->color('gray')
                ->extraAttributes(['class' => 'hover:text-danger-600 dark:hover:text-danger-400'], merge: true))
            ->columnSpanFull();
    }

    private static function moveOptionAction(?OptionCategory $from): Action
    {
        $targets = [];

        foreach (OptionCategory::cases() as $category) {
            if ($category !== $from) {
                $targets[$category->value] = $category->getLabel();
            }
        }

        return Action::make('moveOption')
            ->label(__('custom-attributes::custom-attributes.field.form.options.move'))
            ->icon('lucide-arrow-right-left')
            ->modalHeading(fn (array $arguments, Repeater $component): string => __('custom-attributes::custom-attributes.field.form.options.move_heading', [
                'name' => (string) data_get($component->getRawState(), $arguments['item'].'.name'),
            ]))
            ->schema([
                Select::make('section')
                    ->label(__('custom-attributes::custom-attributes.field.form.options.move_to'))
                    ->options($targets)
                    ->default(array_key_first($targets))
                    ->selectablePlaceholder(false)
                    ->required(),
            ])
            ->modalSubmitActionLabel(__('custom-attributes::custom-attributes.field.form.options.move_submit'))
            ->modalWidth(Width::Small)
            ->action(function (array $arguments, array $data, Repeater $component): void {
                $items = $component->getRawState() ?? [];
                $item = $items[$arguments['item']] ?? null;

                if (! is_array($item) || OptionCategory::tryFrom((string) ($data['section'] ?? '')) === null) {
                    return;
                }

                unset($items[$arguments['item']]);
                $component->rawState($items);

                $livewire = $component->getLivewire();
                $targetPath = Str::beforeLast($component->getStatePath(), '.').'.'.$data['section'];
                $target = data_get($livewire, $targetPath);
                $target = is_array($target) ? $target : [];
                $target[(string) Str::uuid()] = $item;
                data_set($livewire, $targetPath, $target);

                $component->callAfterStateUpdated();
            });
    }

    /**
     * @param  array<int, array<string, mixed>>  $options
     * @return array<string, array<string, array<string, mixed>>>
     */
    public static function optionSectionsState(array $options): array
    {
        $sections = array_fill_keys([...array_column(OptionCategory::cases(), 'value'), self::UNCATEGORIZED], []);

        foreach ($options as $option) {
            $category = OptionCategory::tryFrom((string) data_get($option, 'settings.category'));
            $sections[$category->value ?? self::UNCATEGORIZED][(string) Str::uuid()] = $option;
        }

        return $sections;
    }

    /**
     * Folds the status sections back into one ordered option list, each option carrying the
     * category of the section it sits in, so every writer reads the shape it always has.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function withOptionsFromSections(array $data): array
    {
        $sections = $data['option_sections'] ?? null;
        unset($data['option_sections']);

        if (! is_array($sections) || ! self::showsOptionCategories($data['type'] ?? null)) {
            return $data;
        }

        $options = [];

        foreach ([...array_column(OptionCategory::cases(), 'value'), self::UNCATEGORIZED] as $key) {
            foreach (is_array($sections[$key] ?? null) ? $sections[$key] : [] as $item) {
                $options[] = [...$item, 'settings' => [
                    ...is_array($item['settings'] ?? null) ? $item['settings'] : [],
                    'category' => $key === self::UNCATEGORIZED ? null : $key,
                ]];
            }
        }

        return [...$data, 'options' => $options];
    }

    private static function optionsRepeater(): Repeater
    {
        return Repeater::make('options')
            // The table matches cells to columns by position, so the optional color column comes last.
            ->table(fn (Get $get): array => array_filter([
                TableColumn::make(__('custom-attributes::custom-attributes.field.form.options.name'))->alignStart(),
                self::optionColorsEnabled($get('settings.enable_option_colors'))
                    ? TableColumn::make(__('custom-attributes::custom-attributes.field.form.options.color'))->alignStart()->width('160px')
                    : null,
            ]))
            ->schema(self::optionFields())
            ->columnSpanFull()
            ->requiredUnless('type', function (callable $get) {
                $fieldType = $get('type');
                if (! $fieldType) {
                    return false;
                }

                return CustomAttributesType::toCollection()->acceptsArbitraryValues()->pluck('key')->toArray();
            })
            ->defaultItems(1)
            ->addActionLabel(
                __('custom-attributes::custom-attributes.field.form.options.add')
            )
            ->columnSpanFull()
            ->label(__('custom-attributes::custom-attributes.field.form.options.label'))
            ->visible(
                fn (Get $get): bool => ($fieldType = CustomAttributesType::getFieldType((string) $get('type'))) !== null
                    && $fieldType->dataType->isChoiceField()
                    && ! $fieldType->withoutUserOptions
                    && ! $fieldType->requiresRelationship
                    && ! $fieldType->carriesOptionCategories
            )
            ->reorderable()
            ->reorderAction(fn (Action $action): Action => $action->icon('lucide-grip-vertical'))
            ->deleteAction(fn (Action $action): Action => $action
                ->color('gray')
                ->extraAttributes(['class' => 'hover:text-danger-600 dark:hover:text-danger-400'], merge: true));
    }

    private static function identityFields(): Grid
    {
        return Grid::make(1)
            ->columnSpanFull()
            ->schema([
                TypeField::make('type')
                    ->label(__('custom-attributes::custom-attributes.field.form.type'))
                    ->disabled(fn (?CustomAttribute $record): bool => (bool) $record?->exists)
                    ->live()
                    ->afterStateHydrated(function (
                        Select $component,
                        mixed $state,
                        ?CustomAttribute $record
                    ): void {
                        if (blank($state)) {
                            $component->state(
                                $record->type ?? CustomAttributesType::toCollection()->selectable()->first()->key
                            );
                        }
                    })
                    ->required(),
                TextInput::make('name')
                    ->label(__('custom-attributes::custom-attributes.field.form.name'))
                    ->required()
                    ->autofocus()
                    ->maxLength(50)
                    ->disabled(self::disabledForSystemFields())
                    ->unique(
                        table: CustomAttributes::customAttributeModel(),
                        column: 'name',
                        ignoreRecord: true,
                        modifyRuleUsing: fn (Unique $rule, ?CustomAttribute $record, ManageFieldsTable $livewire): Unique => $rule
                            ->where('entity_type', $record->entity_type ?? $livewire->entityType)
                            ->when(
                                FeatureManager::isEnabled(CustomAttributesFeature::SYSTEM_MULTI_TENANCY),
                                fn (Unique $rule) => $rule->where(
                                    config('custom-attributes.database.column_names.tenant_foreign_key'),
                                    TenantContextService::getCurrentTenantId()
                                )
                            )
                    ),
                Textarea::make('settings.description')
                    ->label(new HtmlString(e(__('custom-attributes::custom-attributes.field.form.description'))
                        .' <span class="fi-fo-field-label-optional">'.e(__('custom-attributes::custom-attributes.field.form.description_optional')).'</span>'))
                    ->placeholder(__('custom-attributes::custom-attributes.field.form.description_placeholder'))
                    ->rows(2)
                    ->maxLength(CustomAttributeSettingsData::MAX_DESCRIPTION),
            ]);
    }

    /**
     * @return array<int, Component>
     */
    public static function schema(): array
    {
        $generalSchema = [
            Hidden::make('entity_type')
                ->default(fn (ManageFieldsTable $livewire): string => $livewire->entityType)
                ->dehydrated(false),
            self::identityFields(),
            Grid::make(2)
                ->columnSpanFull()
                ->schema([
                    Toggle::make('settings.enable_option_colors')
                        ->inline()
                        ->live()
                        ->label(
                            __(
                                'custom-attributes::custom-attributes.field.form.enable_option_colors'
                            )
                        )
                        ->helperText(__('custom-attributes::custom-attributes.field.form.enable_option_colors_help'))
                        ->visible(
                            fn (
                                Get $get
                            ): bool => FeatureManager::isEnabled(CustomAttributesFeature::FIELD_OPTION_COLORS)
                                && CustomAttributesType::getFieldType((string) $get('type'))?->supportsOptionColors === true
                        ),
                    Toggle::make('settings.allow_multiple')
                        ->inline()
                        ->live()
                        ->label(__('custom-attributes::custom-attributes.field.form.allow_multiple'))
                        ->helperText(__('custom-attributes::custom-attributes.field.form.allow_multiple_help'))
                        ->visible(
                            fn (Get $get): bool => FeatureManager::isEnabled(CustomAttributesFeature::FIELD_MULTI_VALUE) &&
                                CustomAttributesType::getFieldType($get('type'))?->supportsMultiValue === true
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
                                'custom-attributes::custom-attributes.field.form.max_values'
                            )
                        )
                        ->helperText(__('custom-attributes::custom-attributes.field.form.max_values_help'))
                        ->numeric()
                        ->minValue(1)
                        ->maxValue(20)
                        ->default(5)
                        ->visible(function (Get $get): bool {
                            $fieldType = CustomAttributesType::getFieldType($get('type'));

                            return FeatureManager::isEnabled(CustomAttributesFeature::FIELD_MULTI_VALUE) &&
                                $fieldType?->supportsMultiValue === true &&
                                $fieldType->requiresRelationship !== true &&
                                $get('settings.allow_multiple') === true;
                        }),
                    Toggle::make('settings.unique_per_entity_type')
                        ->inline()
                        ->label(
                            __(
                                'custom-attributes::custom-attributes.field.form.unique_per_entity_type'
                            )
                        )
                        ->helperText(__('custom-attributes::custom-attributes.field.form.unique_per_entity_type_help'))
                        ->visible(
                            fn (Get $get): bool => FeatureManager::isEnabled(CustomAttributesFeature::FIELD_UNIQUE_VALUE) &&
                                CustomAttributesType::getFieldType($get('type'))?->supportsUniqueConstraint === true
                        )
                        ->disabled(self::disabledForSystemFields())
                        ->default(false),
                ]),

            // Dynamic type-specific settings from field type definition
            ...self::getTypeSettingsSchema(),
            ...CustomAttributes::fieldFormSections(),
        ];

        $generalSchema[] = self::recordConfiguration();

        return [...$generalSchema, self::optionsRepeater(), self::optionSections()];
    }
}
