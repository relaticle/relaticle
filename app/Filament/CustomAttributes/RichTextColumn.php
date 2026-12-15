<?php

declare(strict_types=1);

namespace App\Filament\CustomAttributes;

use App\Support\PlainText;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Support\Str;
use Relaticle\CustomAttributes\Filament\Integration\Base\AbstractTableColumn;
use Relaticle\CustomAttributes\Filament\Integration\Concerns\Tables\ConfiguresColumnLabel;
use Relaticle\CustomAttributes\Filament\Integration\Concerns\Tables\ConfiguresSortable;
use Relaticle\CustomAttributes\Models\Contracts\HasCustomAttributes;
use Relaticle\CustomAttributes\Models\CustomAttribute;

final class RichTextColumn extends AbstractTableColumn
{
    use ConfiguresColumnLabel;
    use ConfiguresSortable;

    private const int CELL_LIMIT = 100;

    private const int TOOLTIP_LIMIT = 500;

    private const string BLOCK_SEPARATOR = ' · ';

    public function make(CustomAttribute $customAttribute): TextColumn
    {
        $column = TextColumn::make($customAttribute->getFieldName());

        $this->configureLabel($column, $customAttribute);
        $this->configureSortable($column, $customAttribute);

        return $column
            ->getStateUsing(fn (HasCustomAttributes $record): ?string => $this->excerpt($record, $customAttribute, self::CELL_LIMIT))
            ->tooltip(function (HasCustomAttributes $record) use ($customAttribute): ?string {
                $text = $this->excerpt($record, $customAttribute, self::TOOLTIP_LIMIT);

                return $text !== null && mb_strlen($text) > self::CELL_LIMIT ? $text : null;
            });
    }

    private function excerpt(HasCustomAttributes $record, CustomAttribute $customAttribute, int $limit): ?string
    {
        $value = $record->getCustomAttributeValue($customAttribute);

        if (! is_string($value) || $value === '') {
            return null;
        }

        $text = str_replace("\n", self::BLOCK_SEPARATOR, PlainText::linesFromHtml($value));

        return $text === '' ? null : Str::limit($text, $limit);
    }
}
