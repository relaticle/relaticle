<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Enums;

use Filament\Support\Contracts\HasDescription;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;

enum OptionCategory: string implements HasDescription, HasIcon, HasLabel
{
    case Unstarted = 'unstarted';
    case Started = 'started';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public function getLabel(): string
    {
        return match ($this) {
            self::Unstarted => __('custom-attributes::custom-attributes.enums.option_category.unstarted'),
            self::Started => __('custom-attributes::custom-attributes.enums.option_category.started'),
            self::Completed => __('custom-attributes::custom-attributes.enums.option_category.completed'),
            self::Cancelled => __('custom-attributes::custom-attributes.enums.option_category.cancelled'),
        };
    }

    public function getDescription(): string
    {
        return match ($this) {
            self::Unstarted => __('custom-attributes::custom-attributes.enums.option_category_description.unstarted'),
            self::Started => __('custom-attributes::custom-attributes.enums.option_category_description.started'),
            self::Completed => __('custom-attributes::custom-attributes.enums.option_category_description.completed'),
            self::Cancelled => __('custom-attributes::custom-attributes.enums.option_category_description.cancelled'),
        };
    }

    public function getIcon(): string
    {
        return match ($this) {
            self::Unstarted => 'lucide-circle-dashed',
            self::Started => 'lucide-circle-dot',
            self::Completed => 'lucide-circle-check',
            self::Cancelled => 'lucide-circle-x',
        };
    }

    public function isTerminal(): bool
    {
        return in_array($this, [self::Completed, self::Cancelled], true);
    }
}
