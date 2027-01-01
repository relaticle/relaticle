<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;

enum MeetingLinkedRecordType: string implements HasColor, HasIcon, HasLabel
{
    case People = 'people';
    case Company = 'company';
    case Opportunity = 'opportunity';

    public function getLabel(): string
    {
        return match ($this) {
            self::People => __('filament/resources/meeting.linked_record_types.people'),
            self::Company => __('filament/resources/meeting.linked_record_types.companies'),
            self::Opportunity => __('filament/resources/meeting.linked_record_types.opportunities'),
        };
    }

    public function getIcon(): string
    {
        return match ($this) {
            self::People => 'lucide-user',
            self::Company => 'lucide-building',
            self::Opportunity => 'lucide-circle-dollar-sign',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::People => 'info',
            self::Company => 'warning',
            self::Opportunity => 'success',
        };
    }
}
