<?php

declare(strict_types=1);

use App\Filament\Resources\CompanyResource\Pages\ListCompanies;
use Filament\Tables\Table;

it('lets customers reorder table columns inside the app panel', function (): void {
    $table = Table::make(new ListCompanies);

    expect($table->hasReorderableColumns())->toBeTrue();
});
