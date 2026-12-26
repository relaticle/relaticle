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
        Schema::table('sequence_runs', function (Blueprint $table): void {
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->string('expected_event')->nullable();
        });
        DB::table('sequence_runs')->where('state', 'pending')->update(['expected_event' => 'review']);
        DB::statement("CREATE INDEX sequence_due ON sequence_runs (wake_at, id) WHERE state = 'waiting' AND wake_at IS NOT NULL");

        Schema::create('sequence_tasks', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('workspace_id')->constrained()->cascadeOnDelete();
            $table->ulid('run_id');
            $table->ulid('step_id');
            $table->foreignUlid('task_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
            $table->foreign(['run_id', 'step_id'])->references(['run_id', 'step_id'])->on('sequence_step_runs')->cascadeOnDelete();
            $table->unique(['run_id', 'step_id']);
        });

        DB::statement('CREATE UNIQUE INDEX sequence_open_task ON sequence_tasks (run_id) WHERE closed_at IS NULL');
    }
};
