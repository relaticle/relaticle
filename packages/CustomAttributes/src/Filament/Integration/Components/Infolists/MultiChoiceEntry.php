<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Components\Infolists;

use Filament\Infolists\Components\Entry;
use Filament\Infolists\Components\TextEntry as BaseTextEntry;
use Relaticle\CustomAttributes\Filament\Integration\Base\AbstractInfolistEntry;
use Relaticle\CustomAttributes\Filament\Integration\Concerns\Shared\ConfiguresBadgeColors;
use Relaticle\CustomAttributes\Models\Contracts\HasCustomAttributes;
use Relaticle\CustomAttributes\Models\CustomAttribute;
use Relaticle\CustomAttributes\Services\ValueResolver\LookupMultiValueResolver;

final class MultiChoiceEntry extends AbstractInfolistEntry
{
    use ConfiguresBadgeColors;

    public function __construct(
        private readonly LookupMultiValueResolver $valueResolver,
    ) {}

    public function make(CustomAttribute $customAttribute): Entry
    {
        $entry = BaseTextEntry::make($customAttribute->getFieldName())
            ->label($customAttribute->name)
            ->badge()
            ->color('gray')
            ->view('custom-attributes::infolists.multi-choice-entry')
            ->state(fn (HasCustomAttributes $record): array => $this->valueResolver->resolve($record, $customAttribute));

        return $this->applyBadgeColorsIfEnabled($entry, $customAttribute);
    }
}
