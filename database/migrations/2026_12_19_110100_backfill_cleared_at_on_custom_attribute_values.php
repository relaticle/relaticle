<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const int CHUNK = 1000;

    public function up(): void
    {
        DB::statement('drop table if exists latest_attribute_clears');
        // The latest change per record and attribute code, kept when it emptied the value and neither enrichment nor autofill made it.
        DB::statement(<<<'SQL'
            create temporary table latest_attribute_clears as
            select * from (
                select distinct on (a.workspace_id, a.subject_type, a.subject_id, c.change ->> 'code')
                    row_number() over (order by a.id) as key, a.workspace_id, a.subject_type, a.subject_id, a.created_at,
                    c.change ->> 'code' as code, c.change ->> 'type' as type, c.change -> 'new' -> 'value' as new_value,
                    a.properties::jsonb ->> 'source' as source
                from activity_log a
                cross join lateral jsonb_array_elements(case
                    when jsonb_typeof(a.properties::jsonb -> 'custom_attribute_changes') = 'array' then a.properties::jsonb -> 'custom_attribute_changes'
                    else '[]'::jsonb
                end) as c(change)
                where a.event = 'custom_attribute_changes'
                order by a.workspace_id, a.subject_type, a.subject_id, c.change ->> 'code', a.id desc
            ) latest
            where coalesce(new_value, 'null'::jsonb) in ('null'::jsonb, '""'::jsonb, '[]'::jsonb)
                and type is distinct from 'relation'
                and (source is null or source not in ('enrichment', 'ai'))
        SQL);
        DB::statement('create index on latest_attribute_clears (key)');

        DB::table('latest_attribute_clears')->select('key')->chunkById(self::CHUNK, function (Collection $clears): void {
            // An attribute created after the clear is another attribute that reuses the code, and a value filled since is no clear.
            DB::update(<<<'SQL'
                update custom_attribute_values v set cleared_at = l.created_at
                from latest_attribute_clears l
                join custom_attributes ca on ca.tenant_id = l.workspace_id and ca.entity_type = l.subject_type and ca.code = l.code
                    and coalesce(ca.created_at, l.created_at) <= l.created_at
                where l.key between ? and ?
                    and v.custom_attribute_id = ca.id and v.tenant_id = l.workspace_id
                    and v.entity_type = l.subject_type and v.entity_id = l.subject_id
                    and v.cleared_at is null
                    and coalesce(v.string_value, '') = '' and coalesce(v.text_value, '') = ''
                    and v.integer_value is null and v.float_value is null and v.boolean_value is null
                    and v.date_value is null and v.datetime_value is null
                    and coalesce(v.json_value::jsonb, '[]'::jsonb) in ('[]'::jsonb, 'null'::jsonb)
            SQL, [$clears->first()->key, $clears->last()->key]);
        }, 'key');

        DB::statement('drop table latest_attribute_clears');
    }
};
