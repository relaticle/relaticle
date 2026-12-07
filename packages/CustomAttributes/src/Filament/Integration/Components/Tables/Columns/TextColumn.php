<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Components\Tables\Columns;

use Filament\Tables\Columns\TextColumn as BaseTextColumn;
use Relaticle\CustomAttributes\Filament\Integration\Base\AbstractTableColumn;
use Relaticle\CustomAttributes\Filament\Integration\Concerns\Tables\ConfiguresColumnLabel;
use Relaticle\CustomAttributes\Filament\Integration\Concerns\Tables\ConfiguresColumnState;
use Relaticle\CustomAttributes\Filament\Integration\Concerns\Tables\ConfiguresSearchable;
use Relaticle\CustomAttributes\Filament\Integration\Concerns\Tables\ConfiguresSortable;
use Relaticle\CustomAttributes\Models\CustomAttribute;

final class TextColumn extends AbstractTableColumn
{
    use ConfiguresColumnLabel;
    use ConfiguresColumnState;
    use ConfiguresSearchable;
    use ConfiguresSortable;

    public function make(CustomAttribute $customAttribute): BaseTextColumn
    {
        $column = BaseTextColumn::make($customAttribute->getFieldName());

        $this->configureLabel($column, $customAttribute);
        $this->configureSortable($column, $customAttribute);
        $this->configureSearchable($column, $customAttribute);
        $this->configureState($column, $customAttribute);

        return $column;
    }
}
