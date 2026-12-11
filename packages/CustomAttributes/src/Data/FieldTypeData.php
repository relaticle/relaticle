<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Data;

use Closure;
use Relaticle\CustomAttributes\Enums\FieldDataType;
use Spatie\LaravelData\Data;
use Stringable;

final class FieldTypeData extends Data implements Stringable
{
    public function __construct(
        public string $key,
        public string $label,
        public string $icon,
        public int $priority,
        public FieldDataType $dataType,
        public string|Closure|null $tableColumn,
        public string|Closure|null $formComponent,
        public string|Closure|null $infolistEntry,
        public bool $searchable = false,
        public bool $sortable = false,
        public bool $withoutUserOptions = false,
        public bool $requiresRelationship = false,
        public bool $supportsPairing = false,
        public bool $carriesOptionCategories = false,
        public bool $acceptsArbitraryValues = false,
        public bool $supportsMultiValue = false,
        public bool $supportsUniqueConstraint = false,
        public bool $supportsOptionColors = false,
        public ?string $settingsDataClass = null,
        public string|Closure|null $settingsSchema = null,
        public bool $systemOnly = false,
    ) {}

    public function __toString(): string
    {
        return $this->key;
    }
}
