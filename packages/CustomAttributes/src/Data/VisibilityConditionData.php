<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Data;

use Relaticle\CustomAttributes\Enums\ConditionSource;
use Relaticle\CustomAttributes\Enums\VisibilityOperator;
use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

#[MapName(SnakeCaseMapper::class)]
final class VisibilityConditionData extends Data
{
    public function __construct(
        public string $field_code,
        public VisibilityOperator $operator,
        public mixed $value,
        public ConditionSource $source = ConditionSource::CustomField,
    ) {}

    public function isModelAttribute(): bool
    {
        return $this->source === ConditionSource::ModelAttribute;
    }

    public function isCustomField(): bool
    {
        return $this->source === ConditionSource::CustomField;
    }

    public function isRelationAttribute(): bool
    {
        return $this->source === ConditionSource::RelationAttribute;
    }
}
