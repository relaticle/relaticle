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
        Schema::create('sequence_signals', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('kind');
            $table->string('event_id');
            $table->string('source');
            $table->ulid('actor_id')->nullable();
            $table->jsonb('data');
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamp('occurred_at');
            $table->timestamp('attempted_at')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamp('created_at');
            $table->unique(['workspace_id', 'kind', 'event_id']);
        });

        DB::statement('CREATE INDEX sequence_signals_unprocessed ON sequence_signals (id) WHERE processed_at IS NULL');
        DB::statement("CREATE INDEX sequence_signals_reply_thread ON sequence_signals (workspace_id, (data->>'thread_id')) WHERE kind = 'reply'");

        Schema::create('sequence_run_messages', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('run_id')->constrained('sequence_runs')->cascadeOnDelete();
            $table->ulid('step_id')->nullable();
            $table->foreignUlid('email_id')->constrained('emails')->cascadeOnDelete();
            $table->string('source');
            $table->ulid('actor_id')->nullable();
            $table->timestamp('created_at');
            $table->unique(['run_id', 'email_id']);
            $table->index('email_id');
        });

        Schema::table('sequence_runs', function (Blueprint $table): void {
            $table->jsonb('suspended')->nullable();
        });
    }
};
