<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Artisan;

return new class extends Migration
{
    // The allowance is decided by the entitlements in code, not by any column, so the command decides which workspaces qualify.
    public function up(): void
    {
        Artisan::queue('enrichment:attributes', ['--force' => true])
            ->onQueue('imports')
            ->delay(now()->addMinutes(5))
            ->afterCommit();
    }
};
