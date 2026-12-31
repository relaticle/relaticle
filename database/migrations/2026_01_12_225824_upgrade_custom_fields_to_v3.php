<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Artisan;

return new class extends Migration
{
    public function up(): void
    {
        // Allow long-running migration
        set_time_limit(0);

        $memoryLimit = ini_parse_quantity(ini_get('memory_limit'));

        if ($memoryLimit > 0 && $memoryLimit < 2048 * 1024 ** 2) {
            ini_set('memory_limit', '2048M');
        }

        // The tables still carry their custom_field names until a later migration renames them.
        $tableNames = config('custom-attributes.database.table_names');
        config(['custom-attributes.database.table_names' => array_map(
            fn (string $table): string => str_replace('custom_attribute', 'custom_field', $table),
            $tableNames,
        )]);

        Artisan::call('custom-attributes:upgrade', [
            '--force' => true,
            '--skip' => 'clear-caches',
        ]);

        config(['custom-attributes.database.table_names' => $tableNames]);
    }
};
