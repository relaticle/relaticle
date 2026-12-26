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
        $this->stripNulCharacters();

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

    // jsonb rejects a NUL character that json accepts, so one stored value would fail the build.
    private function stripNulCharacters(): void
    {
        DB::table('custom_attribute_values')
            ->select(['id', 'json_value'])
            ->whereRaw("strpos(json_value::text, '\\u0000') > 0")
            ->eachById(function (object $row): void {
                DB::table('custom_attribute_values')
                    ->where('id', $row->id)
                    ->whereRaw('json_value::text = ?', [$row->json_value])
                    ->update(['json_value' => json_encode($this->withoutNulCharacters(json_decode($row->json_value, true)), JSON_THROW_ON_ERROR)]);
            });
    }

    private function withoutNulCharacters(mixed $value): mixed
    {
        if (is_string($value)) {
            return str_replace("\0", '', $value);
        }

        if (! is_array($value)) {
            return $value;
        }

        $stripped = array_map($this->withoutNulCharacters(...), $value);

        return array_is_list($stripped)
            ? collect($stripped)->reject(fn (mixed $item): bool => $item === '')->unique(strict: true)->values()->all()
            : $stripped;
    }
};
