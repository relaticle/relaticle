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
        Schema::create('sequence_plan_approvals', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('sequence_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('version_id')->constrained('sequence_versions')->cascadeOnDelete();
            $table->ulid('activated_by');
            $table->char('digest', 64);
            $table->jsonb('terms');
            $table->timestamp('revoked_at')->nullable();
            $table->ulid('revoked_by')->nullable();
            $table->timestamps();
            $table->index(['workspace_id', 'sequence_id', 'version_id']);
        });

        DB::statement('CREATE UNIQUE INDEX sequence_plan_approvals_live ON sequence_plan_approvals (version_id) WHERE revoked_at IS NULL');

        Schema::create('sequence_mailbox_consents', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('sequence_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('connected_account_id')->constrained()->cascadeOnDelete();
            $table->ulid('user_id');
            $table->timestamp('revoked_at')->nullable();
            $table->ulid('revoked_by')->nullable();
            $table->timestamps();
            $table->index(['workspace_id', 'sequence_id']);
        });

        DB::statement('CREATE UNIQUE INDEX sequence_mailbox_consents_live ON sequence_mailbox_consents (sequence_id, connected_account_id) WHERE revoked_at IS NULL');

        Schema::table('sequence_enrollments', function (Blueprint $table): void {
            $table->ulid('credential_user_id')->nullable();
            $table->uuid('oauth_client_id')->nullable();
            $table->unsignedBigInteger('personal_access_token_id')->nullable();
        });
    }
};
