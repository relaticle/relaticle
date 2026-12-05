<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('custom_fields')
            ->select('id')
            ->where(fn (Builder $query): Builder => $query
                ->whereRaw("settings::jsonb @> '{\"visible_in_list\": false}'")
                ->orWhereRaw("settings::jsonb @> '{\"visible_in_view\": false}'")
                ->orWhereRaw("settings::jsonb @> '{\"list_toggleable_hidden\": true}'"))
            ->chunkById(1000, function (Collection $fields): void {
                DB::table('custom_fields')
                    ->whereIn('id', $fields->pluck('id'))
                    ->update(['settings' => DB::raw(
                        "(settings::jsonb || '{\"visible_in_list\": true, \"visible_in_view\": true, \"list_toggleable_hidden\": false}'::jsonb)::json"
                    )]);
            });
    }
};
