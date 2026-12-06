<?php

declare(strict_types=1);

namespace App\Filament\CustomFields;

use App\Support\PlainText;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Support\Str;
use Relaticle\CustomAttributes\Filament\Integration\Base\AbstractTableColumn;
use Relaticle\CustomAttributes\Filament\Integration\Concerns\Tables\ConfiguresColumnLabel;
use Relaticle\CustomAttributes\Filament\Integration\Concerns\Tables\ConfiguresSortable;
use Relaticle\CustomAttributes\Models\Contracts\HasCustomFields;
use Relaticle\CustomAttributes\Models\CustomField;

final class RichTextColumn extends AbstractTableColumn
{
    use ConfiguresColumnLabel;
    use ConfiguresSortable;

    private const int CELL_LIMIT = 100;

    private const int TOOLTIP_LIMIT = 500;

    private const string BLOCK_SEPARATOR = ' · ';

    public function make(CustomField $customField): TextColumn
    {
        $column = TextColumn::make($customField->getFieldName());

        $this->configureLabel($column, $customField);
        $this->configureSortable($column, $customField);

        return $column
            ->getStateUsing(fn (HasCustomFields $record): ?string => $this->excerpt($record, $customField, self::CELL_LIMIT))
            ->tooltip(function (HasCustomFields $record) use ($customField): ?string {
                $text = $this->excerpt($record, $customField, self::TOOLTIP_LIMIT);

                return $text !== null && mb_strlen($text) > self::CELL_LIMIT ? $text : null;
            });
    }

    private function excerpt(HasCustomFields $record, CustomField $customField, int $limit): ?string
    {
        $value = $record->getCustomFieldValue($customField);

        if (! is_string($value) || $value === '') {
            return null;
        }

        $text = str_replace("\n", self::BLOCK_SEPARATOR, PlainText::linesFromHtml($value));

        return $text === '' ? null : Str::limit($text, $limit);
    }
}
