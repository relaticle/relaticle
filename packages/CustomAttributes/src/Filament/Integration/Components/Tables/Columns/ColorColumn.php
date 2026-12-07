<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Components\Tables\Columns;

use Filament\Tables\Columns\ColorColumn as BaseColorColumn;
use Relaticle\CustomAttributes\Filament\Integration\Base\AbstractTableColumn;
use Relaticle\CustomAttributes\Filament\Integration\Concerns\Tables\ConfiguresColumnLabel;
use Relaticle\CustomAttributes\Filament\Integration\Concerns\Tables\ConfiguresColumnState;
use Relaticle\CustomAttributes\Filament\Integration\Concerns\Tables\ConfiguresSearchable;
use Relaticle\CustomAttributes\Models\CustomAttribute;

final class ColorColumn extends AbstractTableColumn
{
    use ConfiguresColumnLabel;
    use ConfiguresColumnState;
    use ConfiguresSearchable;

    public function make(CustomAttribute $customAttribute): BaseColorColumn
    {
        $column = BaseColorColumn::make($customAttribute->getFieldName());

        $this->configureLabel($column, $customAttribute);
        $this->configureSearchable($column, $customAttribute);
        $this->configureState($column, $customAttribute);

        return $column;
    }
}
