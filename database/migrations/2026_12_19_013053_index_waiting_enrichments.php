<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("create index enrichments_waiting_index on enrichments (workspace_id, record_id) where error = 'allowance'");
        DB::statement("create index enrichments_refresh_due_index on enrichments (workspace_id, looked_up_at) where status = 'applied'");
        DB::statement('create index enrichments_prune_due_index on enrichments (looked_up_at) where profile is not null');
    }
};
