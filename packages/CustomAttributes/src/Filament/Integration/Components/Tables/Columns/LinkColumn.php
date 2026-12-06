<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Components\Tables\Columns;

use Filament\Tables\Columns\TextColumn as BaseTextColumn;
use Relaticle\CustomAttributes\Filament\Integration\Base\AbstractTableColumn;
use Relaticle\CustomAttributes\Filament\Integration\Concerns\Tables\ConfiguresColumnLabel;
use Relaticle\CustomAttributes\Filament\Integration\Concerns\Tables\ConfiguresLinkedValues;
use Relaticle\CustomAttributes\Filament\Integration\Concerns\Tables\ConfiguresSearchable;
use Relaticle\CustomAttributes\Models\CustomField;

final class LinkColumn extends AbstractTableColumn
{
    use ConfiguresColumnLabel;
    use ConfiguresLinkedValues;
    use ConfiguresSearchable;

    public function make(CustomField $customField): BaseTextColumn
    {
        $column = BaseTextColumn::make($customField->getFieldName());

        $this->configureLabel($column, $customField);
        $this->configureSearchable($column, $customField);

        return $this->configureLinkedValues(
            $column,
            $customField,
            __('custom-fields::custom-fields.values.all_links'),
            $this->toEntry(...),
        );
    }

    /**
     * @return array{href: string, label: string, copy: string, external: bool}|null
     */
    private function toEntry(mixed $url): ?array
    {
        if (! is_string($url)) {
            return null;
        }

        $href = str_starts_with($url, 'http://') || str_starts_with($url, 'https://') ? $url : 'https://'.$url;

        return [
            'href' => $href,
            'label' => (string) preg_replace('#^(https?://)?(www\.)?#i', '', $url),
            'copy' => $href,
            'external' => true,
        ];
    }
}
