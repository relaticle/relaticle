<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Models\Concerns;

use Relaticle\CustomAttributes\Enums\FieldDataType;
use Relaticle\CustomAttributes\Facades\CustomAttributesType;

trait HasFieldType
{
    /**
     * A retired type, such as `file-upload`, keeps its stored rows but has no definition.
     */
    public function hasKnownType(): bool
    {
        return CustomAttributesType::getFieldType($this->type) !== null;
    }

    public function isChoiceField(): bool
    {
        return $this->typeData->dataType->isChoiceField();
    }

    public function isMultiChoiceField(): bool
    {
        return $this->typeData->dataType->isMultiChoiceField();
    }

    public function isDateField(): bool
    {
        return $this->typeData->dataType === FieldDataType::DATE;
    }
}
