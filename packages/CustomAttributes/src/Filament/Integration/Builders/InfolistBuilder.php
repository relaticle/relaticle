<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Builders;

use Filament\Infolists\Components\Entry;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Relaticle\CustomAttributes\Filament\Integration\Factories\FieldInfolistsFactory;
use Relaticle\CustomAttributes\Models\Contracts\HasCustomAttributes;
use Relaticle\CustomAttributes\Models\CustomAttribute;

final class InfolistBuilder extends BaseBuilder
{
    private bool $hiddenLabels = false;

    private bool $visibleWhenFilled = false;

    /**
     * @return Collection<int, mixed>
     */
    public function values(null|(Model&HasCustomAttributes) $model = null): Collection
    {
        if ($model !== null) {
            $this->forModel($model);
        }

        $fieldInfolistsFactory = resolve(FieldInfolistsFactory::class);

        return $this->getFields()
            ->filter(fn (CustomAttribute $field): bool => $field->typeData->infolistEntry !== null)
            ->map(fn (CustomAttribute $field) => $fieldInfolistsFactory->create($field)
                ->hiddenLabel($this->hiddenLabels)
                ->when($this->visibleWhenFilled, fn (Entry $entry): Entry => $entry->visible(fn (mixed $state): bool => filled($state))))
            ->values();
    }

    public function hiddenLabels(bool $hiddenLabels = true): static
    {
        $this->hiddenLabels = $hiddenLabels;

        return $this;
    }

    public function visibleWhenFilled(bool $visibleWhenFilled = true): static
    {
        $this->visibleWhenFilled = $visibleWhenFilled;

        return $this;
    }
}
