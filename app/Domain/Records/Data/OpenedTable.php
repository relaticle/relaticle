<?php

declare(strict_types=1);

namespace App\Domain\Records\Data;

use App\Data\TableStateData;
use App\Models\SavedView;
use Illuminate\Database\Eloquent\Collection;

final readonly class OpenedTable
{
    /**
     * @param  list<array{column: TableColumn, shown: bool}>  $columns
     * @param  Collection<int, SavedView>  $views
     * @param  list<string>  $viewOrder
     */
    public function __construct(
        public TableStateData $state,
        public array $columns,
        public ?SavedView $activeView,
        public Collection $views,
        public array $viewOrder,
    ) {}

    /**
     * @return array<string, TableColumn>
     */
    public function shownColumns(): array
    {
        return array_column(array_column(array_filter($this->columns, static fn (array $item): bool => $item['shown']), 'column'), null, 'name');
    }
}
