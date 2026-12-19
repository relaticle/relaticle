<?php

declare(strict_types=1);

namespace App\Enums\CustomAttributes;

use App\Enums\CustomAttributeType;
use App\Enums\OptionColor;
use Relaticle\CustomAttributes\Enums\OptionCategory;

enum OpportunityField: string
{
    use CustomAttributeTrait;

    case AMOUNT = 'amount';
    case CLOSE_DATE = 'close_date';
    case STAGE = 'stage';

    /**
     * @return array<string, string>|null
     */
    public function optionKeyColors(): ?array
    {
        return match ($this) {
            self::STAGE => [
                'enums/custom-attributes.opportunity.stage.options.prospecting' => OptionColor::Purple->value,
                'enums/custom-attributes.opportunity.stage.options.qualification' => OptionColor::Blue->value,
                'enums/custom-attributes.opportunity.stage.options.needs_analysis' => OptionColor::Cyan->value,
                'enums/custom-attributes.opportunity.stage.options.value_proposition' => OptionColor::Olive->value,
                'enums/custom-attributes.opportunity.stage.options.id_decision_makers' => OptionColor::Magenta->value,
                'enums/custom-attributes.opportunity.stage.options.perception_analysis' => OptionColor::Amber->value,
                'enums/custom-attributes.opportunity.stage.options.proposal_price_quote' => OptionColor::Pink->value,
                'enums/custom-attributes.opportunity.stage.options.negotiation_review' => OptionColor::Orange->value,
                'enums/custom-attributes.opportunity.stage.options.closed_won' => OptionColor::Green->value,
                'enums/custom-attributes.opportunity.stage.options.closed_lost' => OptionColor::Gray->value,
            ],
            default => null,
        };
    }

    public function getFieldType(): string
    {
        return match ($this) {
            self::AMOUNT => CustomAttributeType::CURRENCY->value,
            self::CLOSE_DATE => CustomAttributeType::DATE->value,
            self::STAGE => CustomAttributeType::STATUS->value,
        };
    }

    public function getDisplayName(): string
    {
        return match ($this) {
            self::AMOUNT => __('enums/custom-attributes.opportunity.amount.name'),
            self::CLOSE_DATE => __('enums/custom-attributes.opportunity.close_date.name'),
            self::STAGE => __('enums/custom-attributes.opportunity.stage.name'),
        };
    }

    /** @return array<string, OptionCategory>|null */
    public function getOptionCategories(): ?array
    {
        return match ($this) {
            self::STAGE => [
                __('enums/custom-attributes.opportunity.stage.options.prospecting') => OptionCategory::Unstarted,
                __('enums/custom-attributes.opportunity.stage.options.qualification') => OptionCategory::Started,
                __('enums/custom-attributes.opportunity.stage.options.needs_analysis') => OptionCategory::Started,
                __('enums/custom-attributes.opportunity.stage.options.value_proposition') => OptionCategory::Started,
                __('enums/custom-attributes.opportunity.stage.options.id_decision_makers') => OptionCategory::Started,
                __('enums/custom-attributes.opportunity.stage.options.perception_analysis') => OptionCategory::Started,
                __('enums/custom-attributes.opportunity.stage.options.proposal_price_quote') => OptionCategory::Started,
                __('enums/custom-attributes.opportunity.stage.options.negotiation_review') => OptionCategory::Started,
                __('enums/custom-attributes.opportunity.stage.options.closed_won') => OptionCategory::Completed,
                __('enums/custom-attributes.opportunity.stage.options.closed_lost') => OptionCategory::Cancelled,
            ],
            default => null,
        };
    }
}
