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
        Schema::create('sequence_trigger_switches', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('sequence_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('version_id')->unique()->constrained('sequence_versions')->cascadeOnDelete();
            $table->string('entity');
            $table->string('event');
            $table->string('field')->nullable();
            $table->string('value')->nullable();
            $table->boolean('imports')->default(false);
            $table->boolean('mailbox')->default(false);
            $table->ulid('owner_id');
            $table->timestamp('live_since');
            $table->ulid('automatic_by')->nullable();
            $table->timestamp('automatic_at')->nullable();
            $table->timestamp('off_at')->nullable();
            $table->ulid('off_by')->nullable();
            $table->timestamps();
        });

        DB::statement('CREATE INDEX sequence_trigger_switches_live ON sequence_trigger_switches (workspace_id) WHERE off_at IS NULL');

        Schema::create('sequence_proposals', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('sequence_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('version_id')->constrained('sequence_versions')->cascadeOnDelete();
            $table->foreignUlid('signal_id')->constrained('sequence_signals')->cascadeOnDelete();
            $table->string('target_type');
            $table->ulid('target_id');
            $table->ulid('recipient_id')->nullable();
            $table->string('state');
            $table->string('unclear')->nullable();
            $table->jsonb('detail');
            $table->ulid('enrollment_id')->nullable();
            $table->ulid('resolved_by')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamp('matched_at');
            $table->timestamps();
            $table->unique(['version_id', 'signal_id']);
            $table->index(['workspace_id', 'sequence_id', 'state']);
        });

        DB::statement("CREATE UNIQUE INDEX sequence_proposals_open ON sequence_proposals (sequence_id, target_type, target_id) WHERE state = 'open'");

        Schema::table('sequence_signals', function (Blueprint $table): void {
            $table->jsonb('outcomes')->nullable();
        });
    }
};
