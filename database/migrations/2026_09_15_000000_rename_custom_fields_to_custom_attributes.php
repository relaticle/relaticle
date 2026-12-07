<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** @var list<string> */
    private const array JSON_COLUMNS = [
        'pending_actions.action_data',
        'pending_actions.display_data',
        'pending_actions.result_data',
        'saved_views.state',
        'table_layouts.state',
        'table_preferences.state',
        'imports.column_mappings',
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
                'properties' => DB::raw("replace(properties::text, '\"custom_field_changes\"', '\"custom_attribute_changes\"')::json"),
            ]);
        });

        DB::table('pending_actions')->where('entity_type', 'custom_field')->update(['entity_type' => 'custom_attribute']);
        DB::table('pending_actions')->where('action_class', 'like', '%CustomField%')->update(['action_class' => DB::raw("replace(action_class, 'CustomField', 'CustomAttribute')")]);

        foreach (self::JSON_COLUMNS as $qualified) {
            [$table, $column] = explode('.', $qualified);
            $type = DB::scalar('select data_type from information_schema.columns where table_schema = current_schema() and table_name = ? and column_name = ?', [$table, $column]);

            if ($type === null) {
                continue;
            }

            DB::table($table)->select('id')->where(DB::raw("{$column}::text"), 'like', '%ustom%ield%')->chunkById(500, function (Collection $rows) use ($table, $column, $type): void {
                DB::table($table)->whereIn('id', $rows->pluck('id'))->update([
                    $column => DB::raw("replace(replace({$column}::text, 'custom_field', 'custom_attribute'), 'CustomField', 'CustomAttribute')::{$type}"),
                ]);
            });
        }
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
