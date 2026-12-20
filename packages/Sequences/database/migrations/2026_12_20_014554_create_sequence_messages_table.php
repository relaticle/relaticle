<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sequence_messages', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('run_id')->constrained('sequence_runs')->cascadeOnDelete();
            $table->ulid('step_id');
            $table->string('revision', 64);
            $table->string('state', 16);
            $table->foreignUlid('draft_id')->nullable()->unique()->constrained('emails')->nullOnDelete();
            $table->foreignUlid('email_id')->nullable()->unique()->constrained('emails')->nullOnDelete();
            $table->ulid('approved_by')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('handed_at')->nullable();
            $table->boolean('resend')->default(false);
            $table->timestamps();
            $table->unique(['run_id', 'step_id']);
        });
    }
};
