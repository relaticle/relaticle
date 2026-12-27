<?php

declare(strict_types=1);

namespace App\Filament\Tables;

use App\Models\CustomAttribute;
use Carbon\CarbonInterface;
use Filament\Support\Facades\FilamentTimezone;
use Filament\Tables\Columns\Column;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Js;
use Illuminate\Support\Number;
use Illuminate\Support\Str;
use Relaticle\CustomAttributes\Models\Contracts\HasCustomAttributes;

final class ResizableColumns
{
    // Cell padding, the options button reserve, the type icon and the sort chevron take 94px,
    // so the floor keeps a few characters of the name beside them.
    public const int MIN_WIDTH = 120;

    public const int MAX_WIDTH = 1000;

    public const int DEFAULT_COLUMN_WIDTH = 180;

    /**
     * @param  array<string, int>  $widths
     * @param  list<string>  $pinned
     * @param  array<string, ?CustomAttribute>  $datesAndAmounts
     */
    public static function apply(Table $table, array $widths, array $pinned, string $title, array $datesAndAmounts): Table
    {
        foreach ($table->getColumns() as $name => $column) {
            $width = $widths[$name] ?? self::pixels($column->getWidth()) ?? self::DEFAULT_COLUMN_WIDTH;

            self::stamp($column, $name, self::clamp($width), in_array($name, $pinned, true), match (true) {
                $name === $title => ['data-column-title' => '1'],
                array_key_exists($name, $datesAndAmounts) => ['data-column-trailing' => '1'],
                default => [],
            });

            if (array_key_exists($name, $datesAndAmounts)) {
                $column->extraCellAttributes(fn (Model $record): array => ['data-phone-date' => self::phoneDate($record, $name, $datesAndAmounts[$name])], merge: true);
            }
        }

        return $table;
    }

    public static function clamp(int $width): int
    {
        return (int) Number::clamp($width, self::MIN_WIDTH, self::MAX_WIDTH);
    }

    // A phone row has room for "Dec 28" and "3d ago". The full date is on the record.
    public static function phoneDate(Model $record, string $name, ?CustomAttribute $attribute): ?string
    {
        $date = $attribute instanceof CustomAttribute && $record instanceof HasCustomAttributes
            ? $record->getCustomAttributeValue($attribute)
            : $record->getAttribute($name);

        if (! $date instanceof CarbonInterface) {
            return null;
        }

        if ($name === Model::UPDATED_AT) {
            return $date->diffForHumans(short: true);
        }

        if (! $attribute?->isDateField()) {
            $date = $date->setTimezone(FilamentTimezone::get());
        }

        return $date->isoFormat($date->year === now(FilamentTimezone::get())->year ? __('formats.iso.date_without_year') : 'll');
    }

    private static function pixels(string|int|null $width): ?int
    {
        return preg_match('/^(\d+)(px)?$/', (string) $width, $match) === 1 ? (int) $match[1] : null;
    }

    /**
     * @param  array<string, string>  $phoneRow
     */
    private static function stamp(Column $column, string $name, int $width, bool $isPinned, array $phoneRow): void
    {
        $min = self::MIN_WIDTH;
        $max = self::MAX_WIDTH;
        $columnId = (string) Str::of($name)->camel()->kebab();
        $style = "min-width: {$width}px; width: {$width}px; max-width: {$width}px";
        $attributes = [
            'data-resizable-width' => (string) $width,
            'data-resizable-column-id' => $columnId,
            'data-column-pinned' => $isPinned ? '1' : '0',
            // phone-lists.css lays a phone row out from these marks and the member's own column order.
            ...$phoneRow,
        ];

        $column->extraHeaderAttributes([
            ...$attributes,
            'data-column-hideable' => $column->isToggleable() ? '1' : '0',
            'data-column-sortable' => $column->isSortable() ? '1' : '0',
            'x-data' => 'resizableColumn('.Js::from($name).', '.Js::from($columnId).", {$min}, {$max})",
            'class' => 'fi-ta-resizable-header',
            'style' => $style,
        ]);

        $column->extraCellAttributes([...$attributes, 'style' => "{$style}; overflow: hidden"]);

        // Filament appends the column's own width after the header style, where the last width wins.
        $column->width("{$width}px");
    }
}
