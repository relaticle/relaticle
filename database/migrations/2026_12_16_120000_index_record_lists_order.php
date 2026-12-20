<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public $withinTransaction = false;

    private const array TABLES = ['companies', 'people', 'opportunities', 'tasks', 'notes'];

    public function up(): void
    {
        foreach (self::TABLES as $table) {
            $index = "idx_{$table}_workspace_list_order";

            $this->dropInvalidIndex($index);

            DB::statement("create index concurrently if not exists {$index} on {$table} (workspace_id, created_at desc, id desc) where deleted_at is null");
        }
    }

    // A failed concurrent build leaves an invalid index behind, and `if not exists` would skip it on the retry.
    private function dropInvalidIndex(string $index): void
    {
        $isInvalid = DB::table('pg_index')
            ->join('pg_class', 'pg_class.oid', '=', 'pg_index.indexrelid')
            ->where('pg_class.relname', $index)
            ->where('pg_index.indisvalid', false)
            ->exists();

        if ($isInvalid) {
            DB::statement("drop index concurrently {$index}");
        }
    }
};
