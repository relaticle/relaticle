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
        Schema::create('trial_credit_grants', function (Blueprint $table): void {
            $table->ulid('user_id')->primary();
            // Deleting the first workspace must not issue the owner another grant.
            $table->ulid('workspace_id');
        });

        DB::table('trial_credit_grants')->insertUsing(['user_id', 'workspace_id'], DB::table('workspaces')
            ->selectRaw('distinct on (user_id) user_id, id')
            ->whereNotNull('pro_trial_used_at')->whereNotNull('user_id')
            ->orderBy('user_id')->oldest('pro_trial_used_at')->orderBy('id'));

        Schema::table('workspaces', function (Blueprint $table): void {
            $table->timestamp('admin_trial_ends_at')->nullable();
        });

        // Some grants predate the trial audit log. Preserve the previous rule only during migration.
        DB::table('workspaces')->where('trial_ends_at', '>', now())
            ->whereRaw("trial_ends_at > pro_trial_used_at + interval '14 days'")
            ->whereRaw("(trial_extended_at is null or trial_ends_at > trial_extended_at + interval '7 days')")
            ->update(['admin_trial_ends_at' => DB::raw('trial_ends_at')]);
    }
};
