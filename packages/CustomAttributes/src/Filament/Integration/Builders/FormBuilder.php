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

        return $this->getFields()->map(fn (CustomAttribute $customAttribute) => $fieldComponentFactory->create($customAttribute));
    }
}
