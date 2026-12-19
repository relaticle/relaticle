<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("create index enrichments_waiting_index on enrichments (workspace_id, record_id) where error = 'allowance'");
    }
};
