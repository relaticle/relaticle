<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Enums;

/**
 * Field categories for a unified classification system.
 */
enum FieldDataType: string
{
    case STRING = 'string';
    case TEXT = 'text';
    case NUMERIC = 'numeric';
    case FLOAT = 'float';
    case DATE = 'date';
    case DATE_TIME = 'date_time';
    case BOOLEAN = 'boolean';
    case SINGLE_CHOICE = 'single_choice';
    case MULTI_CHOICE = 'multi_choice';
    case FILE = 'file';

    /**
     * Check if this category represents optionable fields.
     */
    public function isChoiceField(): bool
    {
        return in_array($this, [
            self::SINGLE_CHOICE,
            self::MULTI_CHOICE,
        ], true);
    }

    public function isMultiChoiceField(): bool
    {
        return $this === self::MULTI_CHOICE;
    }

    /**
     * Check if this category represents date or datetime fields.
     */
    public function isDateOrDateTime(): bool
    {
        return in_array($this, [
            self::DATE,
            self::DATE_TIME,
        ], true);
    }

    public function isTimestamp(): bool
    {
        return $this === self::DATE_TIME;
    }

    public function isFloat(): bool
    {
        return $this === self::FLOAT;
    }

    public function isBoolean(): bool
    {
        return $this === self::BOOLEAN;
    }

    /**
     * Get compatible operators for this field category.
     *
     * @return array<int, VisibilityOperator>
     */
    public function getCompatibleOperators(): array
    {
        return match ($this) {
            self::STRING, self::TEXT => [
                VisibilityOperator::EQUALS,
                VisibilityOperator::NOT_EQUALS,
                VisibilityOperator::CONTAINS,
                VisibilityOperator::NOT_CONTAINS,
                VisibilityOperator::IS_EMPTY,
                VisibilityOperator::IS_NOT_EMPTY,
            ],
            self::NUMERIC, self::FLOAT, self::DATE, self::DATE_TIME => [
                VisibilityOperator::EQUALS,
                VisibilityOperator::NOT_EQUALS,
                VisibilityOperator::GREATER_THAN,
                VisibilityOperator::LESS_THAN,
                VisibilityOperator::IS_EMPTY,
                VisibilityOperator::IS_NOT_EMPTY,
            ],
            self::BOOLEAN => [
                VisibilityOperator::EQUALS,
                VisibilityOperator::IS_EMPTY,
                VisibilityOperator::IS_NOT_EMPTY,
            ],
            self::SINGLE_CHOICE => [
                VisibilityOperator::EQUALS,
                VisibilityOperator::NOT_EQUALS,
                VisibilityOperator::IS_EMPTY,
                VisibilityOperator::IS_NOT_EMPTY,
            ],
            self::MULTI_CHOICE => [
                VisibilityOperator::CONTAINS,
                VisibilityOperator::NOT_CONTAINS,
                VisibilityOperator::IS_EMPTY,
                VisibilityOperator::IS_NOT_EMPTY,
            ],
            self::FILE => [
                VisibilityOperator::IS_EMPTY,
                VisibilityOperator::IS_NOT_EMPTY,
            ],
        };
    }

    /**
     * Get operator values formatted for Filament select options.
     *
     * @return array<string, string>
     */
    public function getCompatibleOperatorOptions(): array
    {
        return collect($this->getCompatibleOperators())
            ->mapWithKeys(fn (VisibilityOperator $operator): array => [$operator->value => $operator->getLabel()])
            ->all();
    }
}
