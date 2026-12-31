<?php

declare(strict_types=1);

namespace App\Web\Settings\Presenters;

use App\Support\Words;

/**
 * What a list with pages says around its rows.
 */
final readonly class ListWords
{
    /**
     * @return array<string, mixed>
     */
    public static function all(): array
    {
        return [
            'load_failed' => Words::of('filament/panel.tables.load_failed'),
            'filtering' => [
                'open' => __('filament-tables::table.actions.filter.label'),
                'search' => Words::of('filament-tables::table.fields.search'),
                'filters' => Words::of('filament-tables::table.filters'),
            ],
            'ui' => array_map(trans()->string(...), [
                'actions' => 'filament-actions::group.trigger.label',
                'search' => 'filament-tables::table.fields.search.label',
                'pagination' => 'filament::components/pagination.label',
                'per_page' => 'filament::components/pagination.fields.records_per_page.label',
                'go_to_page' => 'filament::components/pagination.actions.go_to_page.label',
                'previous' => 'filament::components/pagination.actions.previous.label',
                'next' => 'filament::components/pagination.actions.next.label',
            ]),
        ];
    }
}
