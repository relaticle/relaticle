<?php

declare(strict_types=1);

namespace App\Filament\Tables;

use App\Models\CustomAttribute;
use App\Support\ColumnWidth;
use App\Support\CustomAttributes\PhoneValue;
use Filament\Support\Facades\FilamentTimezone;
use Filament\Tables\Columns\Column;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Js;
use Illuminate\Support\Str;

final class ResizableColumns
{
    /**
     * @param  array<string, int>  $widths
     * @param  list<string>  $pinned
     * @param  array<string, ?CustomAttribute>  $datesAndAmounts
     */
    public static function apply(Table $table, array $widths, array $pinned, string $title, array $datesAndAmounts): Table
    {
        foreach ($table->getColumns() as $name => $column) {
            $width = $widths[$name] ?? self::pixels($column->getWidth()) ?? ColumnWidth::DEFAULT;

            self::stamp($column, $name, ColumnWidth::clamp($width), in_array($name, $pinned, true), match (true) {
                $name === $title => ['data-column-title' => '1'],
                array_key_exists($name, $datesAndAmounts) => ['data-column-trailing' => '1'],
                default => [],
            });

            if (array_key_exists($name, $datesAndAmounts)) {
                $column->extraCellAttributes(fn (Model $record): array => ['data-phone-date' => PhoneValue::date($record, $name, $datesAndAmounts[$name], FilamentTimezone::get())], merge: true);
            }
        }

        return $table;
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
        $min = ColumnWidth::MIN;
        $max = ColumnWidth::MAX;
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
