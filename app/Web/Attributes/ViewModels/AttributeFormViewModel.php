<?php

declare(strict_types=1);

namespace App\Web\Attributes\ViewModels;

use App\Actions\CustomAttributes\CreateCustomAttribute;
use App\Enums\CrmEntity;
use App\Enums\OptionColor;
use App\Models\CustomAttribute;
use App\Models\CustomAttributeOption;
use App\Models\CustomAttributeRelationship;
use App\Models\Workspace;
use App\Support\CustomAttributeDefinitionValidator;
use App\Support\IconPath;
use App\Support\Words;
use App\Web\Attributes\Presenters\AutofillChoices;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Support\Str;
use Relaticle\CustomAttributes\Data\CustomAttributeSettingsData;
use Relaticle\CustomAttributes\Data\EntityConfigurationData;
use Relaticle\CustomAttributes\Data\FieldTypeData;
use Relaticle\CustomAttributes\Enums\CustomAttributesFeature;
use Relaticle\CustomAttributes\Enums\LinkSide;
use Relaticle\CustomAttributes\Enums\OptionCategory;
use Relaticle\CustomAttributes\Enums\RelationshipCardinality;
use Relaticle\CustomAttributes\Facades\CustomAttributesType;
use Relaticle\CustomAttributes\Facades\Entities;
use Relaticle\CustomAttributes\FeatureSystem\FeatureManager;
use Relaticle\CustomAttributes\Support\CurrencyProvider;
use Relaticle\Enrichment\Data\AutofillSetting;
use Relaticle\Enrichment\Enums\AutofillType;
use Relaticle\Enrichment\Kinds\AttributesAutofill;

/**
 * Everything the form of one attribute needs, new or saved.
 *
 * @implements Arrayable<string, mixed>
 */
final readonly class AttributeFormViewModel implements Arrayable
{
    public function __construct(
        private AutofillChoices $autofill,
        private Workspace $workspace,
        private CrmEntity $entity,
        private ?CustomAttribute $attribute = null,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $types = $this->types();
        $isMoney = ! $this->attribute instanceof CustomAttribute || $types[0]['isMoney'];

        return [
            'saved' => $this->attribute instanceof CustomAttribute ? $this->saved($this->attribute) : null,
            'types' => $types,
            'autofill' => $this->autofill->of($this->attribute ?? new CustomAttribute()->forceFill(['tenant_id' => $this->workspace->getKey(), 'entity_type' => $this->entity->value]), AutofillType::cases()),
            'source' => $this->entity->value,
            'entities' => $this->entities(),
            'cardinalities' => array_map(static fn (RelationshipCardinality $cardinality): array => [
                'value' => $cardinality->value,
                'label' => $cardinality->getLabel(),
                'isEven' => $cardinality->inverse() === $cardinality,
            ], RelationshipCardinality::cases()),
            'currencies' => $isMoney ? $this->choices(CurrencyProvider::getOptions()) : [],
            'decimals' => $isMoney ? $this->choices(CurrencyProvider::decimalOptions()) : [],
            'currency' => config('custom-attributes.currency.default_code', 'USD'),
            'colors' => $this->choices(OptionColor::options()),
            'sections' => array_map(static fn (OptionCategory $category): array => [
                'value' => $category->value,
                'label' => $category->getLabel(),
                'hint' => $category->getDescription(),
                'icon' => IconPath::for($category->getIcon()),
                // The option a new status starts with.
                'first' => $category === OptionCategory::Cancelled ? null : __("custom-attributes::custom-attributes.field.form.options.defaults.{$category->value}"),
            ], OptionCategory::cases()),
            'limits' => [
                'name' => CustomAttributeDefinitionValidator::NAME_MAX_LENGTH,
                'options' => CustomAttributeDefinitionValidator::maxOptions(),
                'description' => CustomAttributeSettingsData::MAX_DESCRIPTION,
            ],
            'strings' => $this->words(),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function types(): array
    {
        if (! $this->attribute instanceof CustomAttribute) {
            return array_values(CustomAttributesType::toCollection()->selectable()->toBase()->map(fn (FieldTypeData $type): array => $this->type($type, $this->autofillTypes($type->key)))->all());
        }

        $type = CustomAttributesType::getFieldType($this->attribute->type);
        $autofill = AttributesAutofill::offers($this->attribute) && AttributesAutofill::allowed($this->workspace->getKey()) ? AttributesAutofill::typesFor($this->attribute) : [];

        // A retired type still names itself, and offers nothing of its own.
        return [$type instanceof FieldTypeData ? $this->type($type, $autofill) : ['value' => $this->attribute->type, 'label' => Str::headline($this->attribute->type), 'isMoney' => false, 'autofill' => []]];
    }

    /**
     * @param  list<AutofillType>  $autofill
     * @return array<string, mixed>
     */
    private function type(FieldTypeData $type, array $autofill): array
    {
        return [
            'value' => $type->key,
            'label' => $type->label,
            'icon' => IconPath::for($type->icon),
            'hasColors' => $type->supportsOptionColors && FeatureManager::isEnabled(CustomAttributesFeature::FIELD_OPTION_COLORS),
            'hasMany' => $type->supportsMultiValue && FeatureManager::isEnabled(CustomAttributesFeature::FIELD_MULTI_VALUE),
            'hasUnique' => $type->supportsUniqueConstraint && FeatureManager::isEnabled(CustomAttributesFeature::FIELD_UNIQUE_VALUE),
            'hasOptions' => $type->dataType->isChoiceField() && ! $type->withoutUserOptions && ! $type->requiresRelationship,
            'needsOptions' => in_array($type->key, CreateCustomAttribute::CHOICE_TYPES, true),
            'hasSections' => $type->carriesOptionCategories,
            'isLink' => $type->requiresRelationship,
            'isPaired' => $type->supportsPairing,
            'isMoney' => $type->key === 'currency',
            'autofill' => array_column($autofill, 'value'),
        ];
    }

    /**
     * @return list<AutofillType>
     */
    private function autofillTypes(string $type): array
    {
        return AttributesAutofill::supports($this->entity->value, $type) && AttributesAutofill::allowed($this->workspace->getKey())
            ? AttributesAutofill::types($this->workspace, $type)
            : [];
    }

    /**
     * The record types a link can lead to, as they stand alone and as they stand in a sentence.
     *
     * @return list<array<string, string>>
     */
    private function entities(): array
    {
        return array_values(Entities::asLookupSources()->toBase()->map(static fn (EntityConfigurationData $entity): array => [
            'value' => $entity->getAlias(),
            'label' => $entity->getLabelPlural(),
            'title' => Str::ucfirst($entity->getLabelSingular()),
            'icon' => IconPath::for($entity->getIcon()),
            'one' => $entity->getSentenceLabel(),
            'many' => $entity->getSentenceLabel(plural: true),
        ])->all());
    }

    /**
     * @return array<string, mixed>
     */
    private function saved(CustomAttribute $attribute): array
    {
        $settings = $attribute->settings;
        $currency = $attribute->getCurrencySettings();

        return [
            'id' => $attribute->id,
            'name' => $attribute->name,
            'isSystem' => $attribute->isSystemDefined(),
            'description' => $settings->description ?? '',
            'hasColors' => $settings->enable_option_colors,
            'hasMany' => $settings->allow_multiple,
            'max' => $settings->max_values,
            'isUnique' => $settings->unique_per_entity_type,
            'currency' => ['code' => $currency->currencyCode, 'display' => $currency->displayType, 'decimals' => $currency->decimalPlaces],
            'autofill' => AutofillSetting::of($attribute)->stored(),
            'link' => $this->link($attribute),
            'options' => $attribute->options->map(static fn (CustomAttributeOption $option): array => [
                'id' => $option->id,
                'name' => $option->name,
                'color' => $option->settings->color,
                'section' => $option->settings->category?->value,
            ])->all(),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function link(CustomAttribute $attribute): ?array
    {
        $definition = $attribute->relationshipDefinition();

        if (! $definition instanceof CustomAttributeRelationship) {
            return null;
        }

        $cardinality = $definition->orientCardinality($attribute, $definition->cardinality);
        $partner = $definition->nearEnd($attribute)->side === LinkSide::From ? $definition->toField : $definition->fromField;

        return [
            'target' => $attribute->targetEntityType(),
            'cardinality' => $cardinality->value,
            'hasMany' => $attribute->allowsMultipleRecords(),
            'isSymmetric' => $definition->is_symmetric,
            'pairedName' => $definition->is_symmetric ? '' : $partner->name ?? '',
            // Choosing one of these unlinks records.
            'narrowing' => array_column(array_filter(RelationshipCardinality::cases(), $cardinality->narrows(...)), 'value'),
        ];
    }

    /**
     * @param  array<array-key, string>  $labels
     * @return list<array{value: string, label: string}>
     */
    private function choices(array $labels): array
    {
        return array_map(static fn (int|string $value, string $label): array => ['value' => (string) $value, 'label' => $label], array_keys($labels), array_values($labels));
    }

    /**
     * @return array<string, mixed>
     */
    private function words(): array
    {
        $isNew = ! $this->attribute instanceof CustomAttribute;

        return [
            'heading' => $isNew ? __('custom-attributes::custom-attributes.field.form.add_field') : __('custom-attributes::custom-attributes.field.actions.edit_modal_heading'),
            'submit' => $isNew ? __('filament-actions::create.single.modal.actions.create.label') : __('filament-actions::edit.single.modal.actions.save.label'),
            'form' => [
                ...Words::of('custom-attributes::custom-attributes.field.form'),
                'choose' => __('custom-attributes::custom-attributes.option.placeholder'),
                'no_results' => __('filament-forms::components.select.no_search_results_message'),
                'search' => __('filament-forms::components.select.search_prompt'),
            ],
            'currency' => Words::of('custom-attributes::custom-attributes.currency'),
            'autofill' => Words::of('enrichment::enrichment.autofill'),
            'ui' => [
                'delete_option' => __('filament-forms::components.repeater.actions.delete.label'),
                'move_option' => __('filament-forms::components.repeater.actions.reorder.label'),
            ],
        ];
    }
}
