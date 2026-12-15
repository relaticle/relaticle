<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** @var array<string, string> */
    private const array JSON_COLUMNS = [
        'pending_actions.action_data' => 'proposal',
        'pending_actions.display_data' => 'proposal',
        'pending_actions.result_data' => 'proposal',
        'saved_views.state' => 'view',
        'table_layouts.state' => 'view',
        'table_preferences.state' => 'view',
        'table_preferences.own_state' => 'view',
        'table_preferences.board_state' => 'view',
        'imports.column_mappings' => 'import',
    ];

    // Only these keys hold identifiers the app wrote; every other string is user data and stays as it is.
    /** @var array<string, list<string>> */
    private const array IDENTIFIER_KEYS = [
        'proposal' => ['_model_class', 'type'],
        'view' => ['name', 'field', 'grouping', 'sort', 'pinned', 'card_attributes'],
        'import' => ['target', 'entityLink'],
    ];

    public function up(): void
    {
        $this->renameTables();
        $this->renameColumns();
        $this->renameConstraintsIndexesAndSequences();
        $this->renameStoredIdentifiers();
    }

    private function renameTables(): void
    {
        foreach ($this->names("select table_name as name from information_schema.tables where table_schema = current_schema() and table_type = 'BASE TABLE' and table_name like 'custom\\_field%'") as $table) {
            DB::statement(sprintf('alter table %s rename to %s', $table, $this->renamed($table)));
        }
    }

    private function renameColumns(): void
    {
        $columns = DB::select("select table_name, column_name from information_schema.columns where table_schema = current_schema() and column_name like '%custom\\_field%'");

        foreach ($columns as $column) {
            DB::statement(sprintf('alter table %s rename column %s to %s', $column->table_name, $column->column_name, $this->renamed($column->column_name)));
        }
    }

    private function renameConstraintsIndexesAndSequences(): void
    {
        $constraints = DB::select("select c.conname, t.relname from pg_constraint c join pg_class t on t.oid = c.conrelid join pg_namespace n on n.oid = t.relnamespace where n.nspname = current_schema() and c.conname like '%custom\\_field%'");

        foreach ($constraints as $constraint) {
            DB::statement(sprintf('alter table %s rename constraint %s to %s', $constraint->relname, $constraint->conname, $this->renamed($constraint->conname)));
        }

        foreach (['i' => 'index', 'S' => 'sequence'] as $kind => $keyword) {
            $relations = $this->names("select c.relname as name from pg_class c join pg_namespace n on n.oid = c.relnamespace where n.nspname = current_schema() and c.relkind = '{$kind}' and c.relname like '%custom\\_field%'");

            foreach ($relations as $relation) {
                DB::statement(sprintf('alter %s %s rename to %s', $keyword, $relation, $this->renamed($relation)));
            }
        }
    }

    private function renameStoredIdentifiers(): void
    {
        DB::table('activity_log')->whereIn('subject_type', ['custom_field', 'custom_field_option'])->chunkById(1000, function (Collection $rows): void {
            foreach (['custom_field', 'custom_field_option'] as $alias) {
                DB::table('activity_log')->whereIn('id', $rows->pluck('id'))->where('subject_type', $alias)->update(['subject_type' => $this->renamed($alias)]);
            }
        });

        DB::table('activity_log')->where('event', 'custom_field_changes')->chunkById(1000, function (Collection $rows): void {
            DB::table('activity_log')->whereIn('id', $rows->pluck('id'))->update([
                'event' => 'custom_attribute_changes',
                'description' => DB::raw("replace(description, 'custom_field_changes', 'custom_attribute_changes')"),
                'properties' => DB::raw("case when jsonb_typeof(properties::jsonb) = 'object' and jsonb_exists(properties::jsonb, 'custom_field_changes') then ((properties::jsonb - 'custom_field_changes') || jsonb_build_object('custom_attribute_changes', properties::jsonb -> 'custom_field_changes'))::json else properties end"),
            ]);
        });

        DB::table('pending_actions')->where('entity_type', 'custom_field')->update(['entity_type' => 'custom_attribute']);
        DB::table('pending_actions')->where('action_class', 'like', '%CustomField%')->update(['action_class' => DB::raw("replace(action_class, 'CustomField', 'CustomAttribute')")]);

        foreach (self::JSON_COLUMNS as $qualified => $shape) {
            [$table, $column] = explode('.', $qualified);

            if (! Schema::hasColumn($table, $column)) {
                continue;
            }

            DB::table($table)->select(['id', $column])->where(DB::raw("{$column}::text"), 'like', '%ustom%ield%')->eachById(function (object $row) use ($table, $column, $shape): void {
                $stored = json_decode((string) $row->{$column}, flags: JSON_THROW_ON_ERROR);
                $flags = JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION;
                $renamed = json_encode($this->renameIdentifiers($stored, self::IDENTIFIER_KEYS[$shape]), $flags);

                if ($renamed !== json_encode($stored, $flags)) {
                    DB::table($table)->where('id', $row->id)->update([$column => $renamed]);
                }
            }, 500);
        }
    }

    /**
     * @param  list<string>  $identifierKeys
     */
    private function renameIdentifiers(mixed $value, array $identifierKeys, bool $isIdentifier = false): mixed
    {
        if (is_string($value)) {
            return $isIdentifier ? $this->renamedIdentifier($value) : $value;
        }

        if (is_array($value)) {
            return array_map(fn (mixed $item): mixed => $this->renameIdentifiers($item, $identifierKeys, $isIdentifier), $value);
        }

        if (! $value instanceof stdClass) {
            return $value;
        }

        $renamed = new stdClass;

        foreach (get_object_vars($value) as $key => $item) {
            $key = (string) $key;

            // Its members are keyed by attribute codes, which users choose, so they move unchanged.
            if (in_array($key, ['custom_fields', 'custom_attributes'], true)) {
                $renamed->custom_attributes = $item;

                continue;
            }

            $renamed->{preg_replace('/^custom_fields\./', 'custom_attributes.', $key)} = $this->renameIdentifiers($item, $identifierKeys, in_array($key, $identifierKeys, true));
        }

        return $renamed;
    }

    private function renamedIdentifier(string $value): string
    {
        return match (true) {
            in_array($value, ['custom_field', 'custom_field_option'], true) => $this->renamed($value),
            preg_match('/^(App|Relaticle)(\\\\\w+)+$/', $value) === 1 => str_replace('CustomField', 'CustomAttribute', $value),
            default => (string) preg_replace('/(^|,)custom_fields([._])/', '$1custom_attributes$2', $value),
        };
    }

    /**
     * @return list<string>
     */
    private function names(string $sql): array
    {
        return array_map(fn (object $row): string => $row->name, DB::select($sql));
    }

    private function renamed(string $name): string
    {
        return substr(str_replace('custom_field', 'custom_attribute', $name), 0, 63);
    }
};
