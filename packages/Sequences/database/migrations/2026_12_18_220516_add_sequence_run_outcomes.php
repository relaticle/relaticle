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
        Schema::table('sequence_run_events', function (Blueprint $table): void {
            $table->ulid('step_id')->nullable();
            $table->string('detail')->nullable();
            $table->char('intent', 64)->nullable();
        });
        Schema::table('sequence_enrollments', function (Blueprint $table): void {
            $table->jsonb('assignments')->nullable();
        });
        Schema::table('sequence_tasks', function (Blueprint $table): void {
            $table->boolean('cancellation_pending')->default(false);
        });

        DB::statement('DROP INDEX sequence_due');
        DB::statement("CREATE INDEX sequence_due ON sequence_runs (wake_at, id) WHERE state IN ('waiting', 'open', 'paused') AND wake_at IS NOT NULL");
    }
};
