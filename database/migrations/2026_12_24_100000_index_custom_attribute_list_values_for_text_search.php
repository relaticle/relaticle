<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public $withinTransaction = false;

    private const string INDEX = 'idx_custom_attribute_values_json_value_trgm';

    public function up(): void
    {
        DB::statement('create extension if not exists pg_trgm');

        $this->dropInvalidIndex();

        DB::statement('create index concurrently if not exists '.self::INDEX.' on custom_attribute_values using gin ((json_value::jsonb::text) gin_trgm_ops)');

        // The planner has no statistics on the indexed expression until the table is analyzed.
        DB::statement('analyze custom_attribute_values');
    }

    // A failed concurrent build leaves an invalid index behind, and `if not exists` would skip it on the retry.
    private function dropInvalidIndex(): void
    {
        $isInvalid = DB::table('pg_index')
            ->join('pg_class', 'pg_class.oid', '=', 'pg_index.indexrelid')
            ->where('pg_class.relname', self::INDEX)
            ->where('pg_index.indisvalid', false)
            ->exists();

        if ($isInvalid) {
            DB::statement('drop index concurrently '.self::INDEX);
        }
    }
};
