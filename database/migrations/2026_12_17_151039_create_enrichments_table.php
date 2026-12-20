<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('enrichments', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('record_type');
            $table->ulid('record_id');
            $table->string('kind');
            $table->foreignUlid('custom_attribute_id')->nullable()->constrained('custom_attributes')->cascadeOnDelete();
            $table->string('status');
            $table->string('source');
            $table->foreignUlid('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->char('inputs_fingerprint', 64)->nullable();
            $table->smallInteger('attempt')->default(0);
            $table->text('candidates')->nullable();
            $table->text('profile')->nullable();
            $table->text('written')->nullable();
            $table->jsonb('dismissed')->nullable();
            $table->string('error')->nullable();
            $table->smallInteger('lookups')->default(0);
            $table->bigInteger('cost_micro')->default(0);
            $table->timestamp('looked_up_at')->nullable();
            $table->date('reserved_month')->nullable();
            $table->timestamps();

            $table->unique(['record_type', 'record_id', 'kind', 'custom_attribute_id'])->nullsNotDistinct();
            $table->index(['workspace_id', 'kind', 'status']);
        });

        Schema::dropIfExists('linkedin_approvals');
    }
};
