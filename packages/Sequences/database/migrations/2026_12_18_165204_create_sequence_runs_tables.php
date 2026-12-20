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
        Schema::create('sequence_runs', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('version_id')->constrained('sequence_versions')->cascadeOnDelete();
            $table->string('state');
            $table->ulid('step_id');
            $table->timestamp('wake_at')->nullable();
            $table->timestamps();
            $table->index(['workspace_id', 'version_id']);
        });

        Schema::create('sequence_step_runs', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('run_id')->constrained('sequence_runs')->cascadeOnDelete();
            $table->ulid('step_id');
            $table->timestamp('original_at');
            $table->timestamp('planned_at');
            $table->timestamps();
            $table->unique(['run_id', 'step_id']);
        });

        Schema::create('sequence_run_events', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('run_id')->constrained('sequence_runs')->cascadeOnDelete();
            $table->string('event_key');
            $table->ulid('actor_id')->nullable();
            $table->string('source');
            $table->string('reason');
            $table->timestamp('occurred_at');
            $table->unique(['run_id', 'event_key']);
        });

        $this->enrollments();
    }

    private function enrollments(): void
    {
        Schema::create('sequence_enrollments', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('sequence_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('run_id')->unique()->constrained('sequence_runs')->cascadeOnDelete();
            $table->foreignUlid('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->ulidMorphs('source', 'sequence_source');
            $table->ulidMorphs('target', 'sequence_target');
            $table->ulid('recipient_id')->nullable();
            $table->string('address')->nullable();
            $table->jsonb('overrides');
            $table->jsonb('protected_values');
            $table->timestamp('ended_at')->nullable();
            $table->timestamps();
            $table->index(['workspace_id', 'sequence_id', 'id']);
            $table->index(['workspace_id', 'address', 'ended_at']);
            $table->index(['workspace_id', 'recipient_id', 'ended_at']);
        });

        DB::statement('CREATE UNIQUE INDEX sequence_open_recipient ON sequence_enrollments
            (workspace_id, sequence_id, target_type, target_id, recipient_id) WHERE ended_at IS NULL AND recipient_id IS NOT NULL');
        DB::statement('CREATE UNIQUE INDEX sequence_open_record ON sequence_enrollments
            (workspace_id, sequence_id, target_type, target_id) WHERE ended_at IS NULL AND recipient_id IS NULL');

        Schema::create('sequence_enrollment_requests', function (Blueprint $table): void {
            $table->foreignUlid('workspace_id')->constrained()->cascadeOnDelete();
            $table->ulid('actor_id');
            $table->string('request_id');
            $table->char('intent', 64);
            $table->string('disposition');
            $table->string('reason');
            $table->ulid('enrollment_id')->nullable();
            $table->timestamp('created_at');
            $table->primary(['workspace_id', 'actor_id', 'request_id'], 'sequence_enrollment_request_key');
        });
    }
};
