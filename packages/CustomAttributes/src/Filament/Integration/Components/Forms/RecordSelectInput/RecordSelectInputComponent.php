<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Components\Forms\RecordSelectInput;

use Closure;
use Filament\Forms\Components\Contracts\HasNestedRecursiveValidationRules as HasNestedRecursiveValidationRulesContract;
use Filament\Forms\Components\Field;
use Relaticle\CustomAttributes\Filament\Integration\Concerns\Forms\SelectsRecords;

/**
 * The one-way record field's input: a searchable select with avatars, showing one record or a
 * row of removable pills.
 *
 * The paired type's picker shares the select through SelectsRecords and adds chips, the inline
 * move confirmation, and provenance on hover.
 */
final class RecordSelectInputComponent extends Field implements HasNestedRecursiveValidationRulesContract
{
    use SelectsRecords;

    protected string $view = 'custom-attributes::forms.record-select-input';

    protected bool|Closure $isInline = false;

    public function inline(bool|Closure $condition = true): static
    {
        $this->isInline = $condition;

        return $this;
    }

    public function isInline(): bool
    {
        return (bool) $this->evaluate($this->isInline);
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpRecordSelect();
    }

    /**
     * A plain select draws no chip, so it says nothing about where a link came from.
     *
     * @return array<string, string>
     */
    private function provenance(): array
    {
        return [];
    }

    /**
     * Whether taking a record could take it away from another holder. The record type never
     * offers that move, so its select never asks.
     */
    public function checksHolderConflicts(): bool
    {
        return false;
    }
}
