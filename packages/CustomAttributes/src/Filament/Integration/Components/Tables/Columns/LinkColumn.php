<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Components\Tables\Columns;

use Filament\Tables\Columns\TextColumn as BaseTextColumn;
use Relaticle\CustomAttributes\Filament\Integration\Base\AbstractTableColumn;
use Relaticle\CustomAttributes\Filament\Integration\Concerns\Tables\ConfiguresColumnLabel;
use Relaticle\CustomAttributes\Filament\Integration\Concerns\Tables\ConfiguresLinkedValues;
use Relaticle\CustomAttributes\Filament\Integration\Concerns\Tables\ConfiguresSearchable;
use Relaticle\CustomAttributes\Models\CustomAttribute;

final class LinkColumn extends AbstractTableColumn
{
    use ConfiguresColumnLabel;
    use ConfiguresLinkedValues;
    use ConfiguresSearchable;

    public function make(CustomAttribute $customAttribute): BaseTextColumn
    {
        $column = BaseTextColumn::make($customAttribute->getFieldName());

        $this->configureLabel($column, $customAttribute);
        $this->configureSearchable($column, $customAttribute);

        return $this->configureLinkedValues(
            $column,
            $customAttribute,
            __('custom-attributes::custom-attributes.values.all_links'),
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
