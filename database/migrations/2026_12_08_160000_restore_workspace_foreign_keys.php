<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public $withinTransaction = false;

    private const array REFERENCED_WITHOUT_PRIMARY_KEY = ['tasks', 'imports', 'custom_attributes'];

    /** @var list<array{0: string, 1: string, 2: string, 3: string, 4?: string}> */
    private const array FOREIGN_KEYS = [
        ['companies', 'workspace_id', 'workspaces', 'cascade'],
        ['companies', 'account_owner_id', 'users', 'set null'],
        ['companies', 'creator_id', 'users', 'set null'],
        ['people', 'workspace_id', 'workspaces', 'cascade'],
        ['people', 'company_id', 'companies', 'set null'],
        ['people', 'creator_id', 'users', 'set null'],
        ['opportunities', 'workspace_id', 'workspaces', 'cascade'],
        ['opportunities', 'company_id', 'companies', 'set null'],
        ['opportunities', 'contact_id', 'people', 'set null'],
        ['opportunities', 'creator_id', 'users', 'set null'],
        ['tasks', 'workspace_id', 'workspaces', 'cascade'],
        ['tasks', 'creator_id', 'users', 'set null'],
        ['task_user', 'task_id', 'tasks', 'cascade'],
        ['task_user', 'user_id', 'users', 'cascade'],
        ['notes', 'workspace_id', 'workspaces', 'cascade'],
        ['notes', 'creator_id', 'users', 'set null'],
        ['imports', 'workspace_id', 'workspaces', 'cascade'],
        ['imports', 'user_id', 'users', 'cascade'],
        ['exports', 'workspace_id', 'workspaces', 'cascade'],
        ['exports', 'user_id', 'users', 'cascade'],
        ['failed_import_rows', 'workspace_id', 'workspaces', 'cascade'],
        ['failed_import_rows', 'import_id', 'imports', 'cascade'],
        ['workspace_user', 'workspace_id', 'workspaces', 'cascade'],
        ['workspace_user', 'user_id', 'users', 'cascade'],
        ['workspace_invitations', 'workspace_id', 'workspaces', 'cascade'],
        ['user_social_accounts', 'user_id', 'users', 'cascade', 'cascade'],
        ['custom_attribute_options', 'custom_attribute_id', 'custom_attributes', 'cascade'],
        ['custom_attribute_values', 'custom_attribute_id', 'custom_attributes', 'cascade'],
    ];

    // Each key is added NOT VALID first, so it holds for new writes while the old rows are cleaned and validated.
    public function up(): void
    {
        $this->restorePrimaryKeys();

        foreach (self::FOREIGN_KEYS as $key) {
            $this->addForeignKey(...$key);
        }

        foreach (self::FOREIGN_KEYS as [$table, $column, $references, $onDelete]) {
            $this->resolveViolations($table, $column, $references, $onDelete);
        }

        $this->deleteRowsOfDeletedRecords();
        $this->validateForeignKeys();
    }

    private function restorePrimaryKeys(): void
    {
        foreach (self::REFERENCED_WITHOUT_PRIMARY_KEY as $table) {
            if (Schema::hasIndex($table, ['id'], 'primary')) {
                continue;
            }

            Schema::table($table, function (Blueprint $blueprint): void {
                $blueprint->primary('id');
            });
        }
    }

    private function addForeignKey(string $table, string $column, string $references, string $onDelete, string $onUpdate = 'no action'): void
    {
        $exists = collect(Schema::getForeignKeys($table))->contains(
            fn (array $key): bool => $key['columns'] === [$column] && $key['foreign_table'] === $references,
        );

        if ($exists) {
            return;
        }

        DB::statement("alter table {$table} add constraint {$table}_{$column}_foreign foreign key ({$column}) references {$references} (id) on delete {$onDelete} on update {$onUpdate} not valid");
    }

    private function resolveViolations(string $table, string $column, string $references, string $onDelete): void
    {
        $violations = DB::table($table)
            ->whereNotNull($column)
            ->whereNotExists(fn (Builder $query): Builder => $query->selectRaw('1')->from($references)->whereColumn("{$references}.id", "{$table}.{$column}"));

        $onDelete === 'cascade' ? $violations->delete() : $violations->update([$column => null]);
    }

    // These rows key on a tenant or a morph link with no foreign key, so no cascade reaches them.
    private function deleteRowsOfDeletedRecords(): void
    {
        foreach (['custom_attribute_values', 'custom_attribute_options', 'custom_attribute_sections', 'custom_attributes'] as $table) {
            DB::table($table)
                ->whereNotNull('tenant_id')
                ->whereNotExists(fn (Builder $query): Builder => $query->selectRaw('1')->from('workspaces')->whereColumn('workspaces.id', "{$table}.tenant_id"))
                ->delete();
        }

        foreach (['noteables' => 'notes', 'taskables' => 'tasks'] as $links => $records) {
            $column = str($records)->singular()->append('_id')->toString();

            DB::table($links)
                ->whereNotExists(fn (Builder $query): Builder => $query->selectRaw('1')->from($records)->whereColumn("{$records}.id", "{$links}.{$column}"))
                ->delete();
        }
    }

    private function validateForeignKeys(): void
    {
        $names = array_map(fn (array $key): string => "{$key[0]}_{$key[1]}_foreign", self::FOREIGN_KEYS);

        $pending = DB::table('pg_constraint')
            ->where('contype', 'f')
            ->where('convalidated', false)
            ->whereIn('conname', $names)
            ->pluck('conname');

        foreach (self::FOREIGN_KEYS as [$table, $column]) {
            if ($pending->contains("{$table}_{$column}_foreign")) {
                DB::statement("alter table {$table} validate constraint {$table}_{$column}_foreign");
            }
        }
    }
};
