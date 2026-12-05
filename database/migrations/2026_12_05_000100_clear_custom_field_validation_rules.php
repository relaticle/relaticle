<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('custom_fields')
            ->select('id')
            ->whereNotNull('validation_rules')
            ->chunkById(1000, function (Collection $fields): void {
                DB::table('custom_fields')
                    ->whereIn('id', $fields->pluck('id'))
                    ->update(['validation_rules' => null]);
            });
    }
};
