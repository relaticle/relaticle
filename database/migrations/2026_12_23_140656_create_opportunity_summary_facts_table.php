<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('opportunity_summary_facts', function (Blueprint $table): void {
            $table->ulid('opportunity_id')->primary();
            $table->ulid('workspace_id')->index();
            $table->double('amount')->nullable();
            $table->text('stage_id')->nullable();
            $table->boolean('has_note');
        });

        DB::statement('ALTER TABLE opportunity_summary_facts ADD COLUMN task_statuses text[] NOT NULL');
        $this->source();
        $this->refresh();
        $this->pendingChanges();
        $this->attributeChanges();
        $this->triggers();

        DB::statement('INSERT INTO opportunity_summary_facts SELECT * FROM live_opportunity_summary_facts');
    }

    private function source(): void
    {
        // Keep raw status IDs so changing a category never rewrites a workspace's opportunities.
        DB::unprepared(<<<'SQL'
            CREATE VIEW live_opportunity_summary_facts AS
            SELECT o.id AS opportunity_id, o.workspace_id,
                (SELECT v.float_value FROM custom_attribute_values v JOIN custom_attributes a ON a.id = v.custom_attribute_id
                 WHERE v.entity_type = 'opportunity' AND v.entity_id = o.id AND v.tenant_id = o.workspace_id
                   AND a.tenant_id = o.workspace_id AND a.entity_type = 'opportunity' AND a.code = 'amount') AS amount,
                (SELECT v.string_value FROM custom_attribute_values v JOIN custom_attributes a ON a.id = v.custom_attribute_id
                 WHERE v.entity_type = 'opportunity' AND v.entity_id = o.id AND v.tenant_id = o.workspace_id
                   AND a.tenant_id = o.workspace_id AND a.entity_type = 'opportunity' AND a.code = 'stage') AS stage_id,
                EXISTS (SELECT FROM noteables l JOIN notes n ON n.id = l.note_id
                        WHERE l.noteable_type = 'opportunity' AND l.noteable_id = o.id
                          AND n.workspace_id = o.workspace_id AND n.deleted_at IS NULL) AS has_note,
                ARRAY(SELECT COALESCE(v.string_value, '') FROM taskables l JOIN tasks t ON t.id = l.task_id
                      LEFT JOIN custom_attributes a ON a.tenant_id = o.workspace_id AND a.entity_type = 'task' AND a.code = 'status'
                      LEFT JOIN custom_attribute_values v ON v.entity_type = 'task' AND v.entity_id = t.id
                        AND v.tenant_id = o.workspace_id AND v.custom_attribute_id = a.id
                      WHERE l.taskable_type = 'opportunity' AND l.taskable_id = o.id
                        AND t.workspace_id = o.workspace_id AND t.deleted_at IS NULL ORDER BY t.id) AS task_statuses
            FROM opportunities o WHERE o.deleted_at IS NULL
            SQL);
    }

    private function refresh(): void
    {
        // A status change can race with a link move. Lock the sources before finding targets, then read after the locks.
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION refresh_opportunity_summary(targets bpchar[], task_ids bpchar[], note_ids bpchar[])
            RETURNS void LANGUAGE plpgsql AS $$
            BEGIN
                task_ids := array_remove(task_ids, NULL);
                note_ids := array_remove(note_ids, NULL);
                PERFORM FROM tasks WHERE id = ANY(task_ids) ORDER BY id FOR NO KEY UPDATE;
                PERFORM FROM notes WHERE id = ANY(note_ids) ORDER BY id FOR NO KEY UPDATE;

                targets := ARRAY(
                    SELECT id FROM unnest(targets) id WHERE id IS NOT NULL
                    UNION SELECT taskable_id FROM taskables WHERE taskable_type = 'opportunity' AND task_id = ANY(task_ids)
                    UNION SELECT noteable_id FROM noteables WHERE noteable_type = 'opportunity' AND note_id = ANY(note_ids)
                );
                IF cardinality(targets) = 0 THEN RETURN; END IF;

                PERFORM FROM opportunities WHERE id = ANY(targets) ORDER BY id FOR NO KEY UPDATE;

                DELETE FROM opportunity_summary_facts f WHERE f.opportunity_id = ANY(targets)
                    AND NOT EXISTS (SELECT FROM opportunities o WHERE o.id = f.opportunity_id AND o.deleted_at IS NULL);
                INSERT INTO opportunity_summary_facts AS f
                    SELECT * FROM live_opportunity_summary_facts WHERE opportunity_id = ANY(targets)
                ON CONFLICT (opportunity_id) DO UPDATE SET
                    workspace_id = excluded.workspace_id, amount = excluded.amount, stage_id = excluded.stage_id,
                    has_note = excluded.has_note, task_statuses = excluded.task_statuses
                WHERE f IS DISTINCT FROM excluded;
            END $$
            SQL);
    }

    private function pendingChanges(): void
    {
        // A relation sync detaches before it attaches. Order locks across both statements, not within each one.
        DB::unprepared(<<<'SQL'
            CREATE TABLE opportunity_summary_changes (
                transaction_id xid8 NOT NULL DEFAULT pg_current_xact_id(),
                opportunity_ids bpchar[], task_ids bpchar[], note_ids bpchar[]
            );
            CREATE INDEX ON opportunity_summary_changes (transaction_id);

            CREATE OR REPLACE FUNCTION flush_opportunity_summary() RETURNS trigger LANGUAGE plpgsql AS $$
            DECLARE
                batch record;
            BEGIN
                IF NOT EXISTS (SELECT FROM opportunity_summary_changes WHERE transaction_id = NEW.transaction_id) THEN
                    RETURN NULL;
                END IF;

                WITH changes AS (
                    DELETE FROM opportunity_summary_changes WHERE transaction_id = NEW.transaction_id RETURNING *
                )
                SELECT ARRAY(SELECT unnest(opportunity_ids) FROM changes) AS opportunities,
                    ARRAY(SELECT unnest(task_ids) FROM changes) AS tasks,
                    ARRAY(SELECT unnest(note_ids) FROM changes) AS notes INTO batch;

                PERFORM refresh_opportunity_summary(batch.opportunities, batch.tasks, batch.notes);
                RETURN NULL;
            END $$;
            CREATE CONSTRAINT TRIGGER flush_opportunity_summary AFTER INSERT ON opportunity_summary_changes
            DEFERRABLE INITIALLY DEFERRED FOR EACH ROW EXECUTE FUNCTION flush_opportunity_summary();
            SQL);
    }

    private function attributeChanges(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION summary_attribute_change() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                INSERT INTO opportunity_summary_changes (opportunity_ids)
                SELECT array_agg(id) FROM opportunities WHERE workspace_id IN (OLD.tenant_id, NEW.tenant_id);
                RETURN NULL;
            END $$;
            CREATE TRIGGER summary_attribute_change AFTER UPDATE OF code, entity_type, tenant_id ON custom_attributes
            FOR EACH ROW WHEN (
                (OLD.code IN ('amount', 'stage', 'status') OR NEW.code IN ('amount', 'stage', 'status'))
                AND (OLD.code, OLD.entity_type, OLD.tenant_id) IS DISTINCT FROM (NEW.code, NEW.entity_type, NEW.tenant_id)
            ) EXECUTE FUNCTION summary_attribute_change();
            SQL);
    }

    private function triggers(): void
    {
        $sources = [
            'opportunities' => ['id, workspace_id, deleted_at', 'id', 'NULL', 'NULL'],
            'tasks' => ['id, workspace_id, deleted_at', 'NULL', 'id', 'NULL'],
            'notes' => ['id, workspace_id, deleted_at', 'NULL', 'NULL', 'id'],
            'taskables' => ['task_id, taskable_type, taskable_id', 'taskable_id', 'task_id', 'NULL', "taskable_type = 'opportunity'"],
            'noteables' => ['note_id, noteable_type, noteable_id', 'noteable_id', 'NULL', 'note_id', "noteable_type = 'opportunity'"],
            'custom_attribute_values' => [
                'tenant_id, entity_id, entity_type, custom_attribute_id, float_value, string_value',
                "CASE WHEN entity_type = 'opportunity' THEN entity_id END",
                "CASE WHEN entity_type = 'task' THEN entity_id END", 'NULL',
                "entity_type IN ('opportunity', 'task') AND (TG_OP = 'DELETE' OR EXISTS (
                    SELECT FROM custom_attributes a WHERE a.id = changes.custom_attribute_id AND a.code IN ('stage', 'amount', 'status')
                ))",
            ],
        ];

        foreach ($sources as $table => $source) {
            [$columns, $targets, $tasks, $notes] = $source;
            $where = $source[4] ?? 'TRUE';
            foreach (['insert' => 'NEW TABLE AS added', 'delete' => 'OLD TABLE AS removed', 'update' => 'OLD TABLE AS removed NEW TABLE AS added'] as $event => $tables) {
                $rows = match ($event) {
                    'insert' => "SELECT $columns FROM added",
                    'delete' => "SELECT $columns FROM removed",
                    'update' => "(SELECT $columns FROM removed EXCEPT SELECT $columns FROM added)
                        UNION ALL (SELECT $columns FROM added EXCEPT SELECT $columns FROM removed)",
                };
                DB::unprepared(<<<SQL
                    CREATE OR REPLACE FUNCTION summary_{$table}_{$event}() RETURNS trigger LANGUAGE plpgsql AS \$\$
                    BEGIN
                        INSERT INTO opportunity_summary_changes (opportunity_ids, task_ids, note_ids)
                        SELECT array_agg(($targets)::bpchar), array_agg(($tasks)::bpchar), array_agg(($notes)::bpchar)
                        FROM ($rows) changes WHERE $where HAVING count(*) > 0;
                        RETURN NULL;
                    END \$\$;
                    CREATE TRIGGER summary_{$event} AFTER $event ON $table REFERENCING $tables
                    FOR EACH STATEMENT EXECUTE FUNCTION summary_{$table}_{$event}();
                    SQL);
            }
        }
    }
};
