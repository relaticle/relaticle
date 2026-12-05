<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Builders;

use Filament\Infolists\Components\Entry;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Relaticle\CustomAttributes\Filament\Integration\Factories\FieldInfolistsFactory;
use Relaticle\CustomAttributes\Models\Contracts\HasCustomFields;
use Relaticle\CustomAttributes\Models\CustomField;

final class InfolistBuilder extends BaseBuilder
{
    private bool $hiddenLabels = false;

    private bool $visibleWhenFilled = false;

    public function build(): InfolistContainer
    {
        return InfolistContainer::make()
            ->builder($this)
            ->forModel($this->explicitModel ?? null)
            ->hiddenLabels($this->hiddenLabels)
            ->visibleWhenFilled($this->visibleWhenFilled)
            ->only($this->only)
            ->except($this->except);
    }

    /**
     * @return Collection<int, mixed>
     */
    public function values(null|(Model&HasCustomFields) $model = null): Collection
    {
        if ($model !== null) {
            $this->forModel($model);
        }

        $fieldInfolistsFactory = resolve(FieldInfolistsFactory::class);

        return $this->getFields()
            ->filter(fn (CustomField $field): bool => $field->typeData->infolistEntry !== null)
            ->map(fn (CustomField $field) => $fieldInfolistsFactory->create($field)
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
