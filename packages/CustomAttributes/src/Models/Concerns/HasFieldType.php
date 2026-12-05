<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Models\Concerns;

use Relaticle\CustomAttributes\Enums\FieldDataType;

trait HasFieldType
{
    public function isChoiceField(): bool
    {
        return $this->typeData?->dataType->isChoiceField() ?? false;
    }

    public function isMultiChoiceField(): bool
    {
        return $this->typeData?->dataType->isMultiChoiceField() ?? false;
    }

    public function isDateField(): bool
    {
        return $this->typeData?->dataType === FieldDataType::DATE;
    }

    public function isDateTimeField(): bool
    {
        return $this->typeData?->dataType === FieldDataType::DATE_TIME;
    }

    public function isFilterable(): bool
    {
        return $this->typeData?->filterable === true;
    }
}
