<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $hq = config('hq.workspace_id');

        if (blank($hq)) {
            return;
        }

        // The codes cloud:sync-good-users writes (GoodUserFacts::CODES), copied so the migration never changes with the code.
        DB::table('custom_attributes')
            ->where('tenant_id', $hq)
            ->where('entity_type', 'people')
            ->whereIn('code', ['signed_up', 'last_active', 'days_used', 'plan', 'uses_via', 'built', 'teammates'])
            ->update(['settings' => DB::raw("(coalesce(settings::jsonb, '{}'::jsonb) || '{\"read_only\": true}'::jsonb)::json")]);
    }
};
