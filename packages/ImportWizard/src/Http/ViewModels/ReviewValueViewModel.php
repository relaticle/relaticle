<?php

declare(strict_types=1);

namespace Relaticle\ImportWizard\Http\ViewModels;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Support\Arrayable;
use Relaticle\ImportWizard\Data\ColumnData;
use Relaticle\ImportWizard\Enums\DateFormat;
use Relaticle\ImportWizard\Enums\NumberFormat;
use Relaticle\ImportWizard\Store\ImportRow;
use Relaticle\ImportWizard\Support\Validation\ValidationError;

/**
 * One value of the file, what it becomes, and what is wrong with it.
 *
 * @implements Arrayable<string, mixed>
 */
final readonly class ReviewValueViewModel implements Arrayable
{
    private string $raw;

    private ?string $correction;

    private ?string $error;

    public function __construct(private ColumnData $column, private ImportRow $row)
    {
        $this->raw = (string) $row->getAttribute('raw_value');
        $correction = $row->getAttribute('correction');
        $this->correction = $correction === null ? null : (string) $correction;
        $this->error = $row->getAttribute('validation_error');
    }

    public static function kind(ColumnData $column): string
    {
        return match (true) {
            $column->getType()->isDateOrDateTime() => 'date',
            $column->getType()->isFloat() => 'number',
            $column->isMultiChoicePredefined() => 'choice',
            $column->isMultiChoiceArbitrary() => 'list',
            default => 'text',
        };
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $count = (int) $this->row->getAttribute('count');
        $error = ValidationError::fromStorageFormat($this->error);
        $isSkipped = (bool) $this->row->getAttribute('is_skipped');

        return [
            'raw' => $this->raw,
            'rows' => trans_choice(':count row|:count rows', $count, ['count' => $count]),
            'value' => $this->correction ?? $this->raw,
            'isBlank' => blank($this->raw),
            'isSkipped' => $isSkipped,
            'isCorrected' => $this->correction !== null,
            'error' => $isSkipped ? null : $error?->getMessage(),
            'itemErrors' => (object) ($error?->getItemErrors() ?? []),
            ...$this->reading(),
        ];
    }

    /**
     * How the value reads in the format of its column. `hint` says why it does not.
     *
     * @return array{text: string, picker: string, hint: ?string}
     */
    private function reading(): array
    {
        return match (self::kind($this->column)) {
            'date' => $this->date(),
            'number' => $this->number(),
            'choice' => ['text' => '', 'picker' => '', 'hint' => $this->error === null ? null : $this->error.' '.__('Select a valid option from the dropdown.')],
            'list' => ['text' => '', 'picker' => '', 'hint' => ValidationError::fromStorageFormat($this->error)?->getMessage()],
            default => ['text' => $this->correction ?? $this->raw, 'picker' => '', 'hint' => $this->error],
        };
    }

    /**
     * @return array{text: string, picker: string, hint: ?string}
     */
    private function date(): array
    {
        $format = $this->column->dateFormat ?? DateFormat::ISO;
        $hasTime = $this->column->getType()->isTimestamp();
        $date = $format->parse($this->correction ?? $this->raw, $hasTime);

        // The date picker writes a correction as ISO, whatever the file holds.
        if (! $date instanceof CarbonImmutable && $this->correction !== null) {
            $date = DateFormat::ISO->parse($this->correction, $hasTime);
        }

        if ($this->error !== null || ! $date instanceof CarbonImmutable) {
            return ['text' => $this->raw, 'picker' => '', 'hint' => trim($this->error.' '.__('Click the edit button or select a different format.'))];
        }

        return ['text' => $format->format($date, $hasTime), 'picker' => $format->toPickerValue($date, $hasTime), 'hint' => null];
    }

    /**
     * @return array{text: string, picker: string, hint: ?string}
     */
    private function number(): array
    {
        $format = $this->column->numberFormat ?? NumberFormat::POINT;
        $value = $this->correction ?? $this->raw;
        $number = $format->parse($value);

        if ($this->error !== null || $number === null) {
            return ['text' => $value, 'picker' => '', 'hint' => $this->error ?? __('import-wizard-new::validation.invalid_number', ['format' => $format->getLabel()])];
        }

        return ['text' => $format->format($number), 'picker' => '', 'hint' => null];
    }
}
