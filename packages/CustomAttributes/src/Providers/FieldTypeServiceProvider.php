<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Providers;

use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\ServiceProvider;
use Relaticle\CustomAttributes\Models\Contracts\HasCustomAttributes;

final class FieldTypeServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Table::configureUsing(function (Table $table): void {
            $table->modifyQueryUsing(function (Builder $query): void {
                $query->when($query->getModel() instanceof HasCustomAttributes, fn (Builder $q) => $q->with('customAttributeValues.customAttribute.options'));
            });
        });
    }
}
