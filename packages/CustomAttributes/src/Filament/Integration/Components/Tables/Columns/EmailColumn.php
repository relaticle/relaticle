<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Components\Tables\Columns;

use Filament\Tables\Columns\TextColumn as BaseTextColumn;
use Relaticle\CustomAttributes\Filament\Integration\Base\AbstractTableColumn;
use Relaticle\CustomAttributes\Filament\Integration\Concerns\Tables\ConfiguresColumnLabel;
use Relaticle\CustomAttributes\Filament\Integration\Concerns\Tables\ConfiguresLinkedValues;
use Relaticle\CustomAttributes\Filament\Integration\Concerns\Tables\ConfiguresSearchable;
use Relaticle\CustomAttributes\Models\CustomAttribute;

final class EmailColumn extends AbstractTableColumn
{
    use ConfiguresColumnLabel;
    use ConfiguresLinkedValues;
    use ConfiguresSearchable;

    public function make(CustomAttribute $customAttribute): BaseTextColumn
    {
        $column = BaseTextColumn::make($customAttribute->getFieldName())->width('200px');

        $this->configureLabel($column, $customAttribute);
        $this->configureSearchable($column, $customAttribute);

        return $this->configureLinkedValues(
            $column,
            $customAttribute,
            __('custom-attributes::custom-attributes.values.all_emails'),
            fn (mixed $email): ?array => is_string($email)
                ? ['href' => 'mailto:'.$email, 'label' => $email, 'copy' => $email, 'external' => false]
                : null,
        );
    }
}
