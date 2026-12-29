<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Builders;

use Illuminate\Support\Collection;
use Relaticle\CustomAttributes\Filament\Integration\Factories\FieldComponentFactory;
use Relaticle\CustomAttributes\Models\CustomAttribute;

final class FormBuilder extends BaseBuilder
{
    public function build(): FormContainer
    {
        return FormContainer::make()
            ->forModel($this->model ?? null)
            ->only($this->only)
            ->except($this->except);
    }

    public function values(): Collection
    {
        $fieldComponentFactory = resolve(FieldComponentFactory::class);

        return $this->getFields()
            // A form that names its fields shows them in that order. Without only() every key ties, so sort_order stands.
            ->sortBy(fn (CustomAttribute $customAttribute): int|string|false => array_search($customAttribute->code, $this->only, true))
            ->values()
            ->map(fn (CustomAttribute $customAttribute) => $fieldComponentFactory->create($customAttribute));
    }
}
