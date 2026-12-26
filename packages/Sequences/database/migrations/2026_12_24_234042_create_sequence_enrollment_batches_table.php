<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sequence_enrollment_batches', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('sequence_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('version_id')->constrained('sequence_versions')->cascadeOnDelete();
            $table->foreignUlid('user_id')->nullable()->constrained()->nullOnDelete();
            $table->jsonb('input');
            $table->integer('total');
            $table->integer('started')->default(0);
            $table->integer('review')->default(0);
            $table->integer('skipped')->default(0);
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
            $table->index(['workspace_id', 'sequence_id', 'id']);
        });

        Schema::table('sequence_enrollments', function (Blueprint $table): void {
            // No foreign key: a removed mailbox must hold the step, and a cleared id would fall back to the default mailbox.
            $table->ulid('connected_account_id')->nullable();
            $table->date('starts_on')->nullable();
            $table->foreignUlid('batch_id')->nullable()->index()->constrained('sequence_enrollment_batches')->nullOnDelete();
            $table->jsonb('ai_texts')->nullable();
        });
    }
};
