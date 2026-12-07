<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Components\Infolists;

use Filament\Infolists\Components\Entry;
use Filament\Infolists\Components\TextEntry as BaseTextEntry;
use Relaticle\CustomAttributes\Filament\Integration\Base\AbstractInfolistEntry;
use Relaticle\CustomAttributes\Filament\Integration\Concerns\Shared\ConfiguresBadgeColors;
use Relaticle\CustomAttributes\Models\CustomAttribute;
use Relaticle\CustomAttributes\Services\ValueResolver\LookupSingleValueResolver;

final class SingleChoiceEntry extends AbstractInfolistEntry
{
    use ConfiguresBadgeColors;

    public function __construct(
        private readonly LookupSingleValueResolver $valueResolver
    ) {}

    public function make(CustomAttribute $customAttribute): Entry
    {
        $entry = BaseTextEntry::make($customAttribute->getFieldName())
            ->label($customAttribute->name);

        $entry = $this->applyBadgeColorsIfEnabled($entry, $customAttribute);

        return $entry->state(fn (mixed $record): string => $this->valueResolver->resolve($record, $customAttribute));
    }
}
