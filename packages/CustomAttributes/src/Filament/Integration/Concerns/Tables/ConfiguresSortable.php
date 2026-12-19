<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Concerns\Tables;

use Filament\Tables\Columns\Column;
use Illuminate\Database\Eloquent\Builder;
use Relaticle\CustomAttributes\Filament\Integration\Concerns\Shared\ConfiguresEncryption;
use Relaticle\CustomAttributes\Models\CustomAttribute;

trait ConfiguresSortable
{
    use ConfiguresEncryption;

    /**
     * Configure sortable behavior for a column.
     */
    protected function configureSortable(Column $column, CustomAttribute $customAttribute): Column
    {
        return $column->sortable(
            condition: $this->isNotEncrypted($customAttribute),
            query: fn (Builder $query, string $direction): Builder => $query->scopes(['orderByCustomAttribute' => [$customAttribute, $direction]]),
        );
    }
}
