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
        Schema::create('sequence_mailbox_requests', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('sequence_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('connected_account_id')->constrained()->cascadeOnDelete();
            $table->ulid('owner_id');
            $table->ulid('requester_id');
            $table->string('status', 20);
            $table->timestamp('decided_at')->nullable();
            $table->ulid('decided_by')->nullable();
            $table->timestamps();
            $table->index(['owner_id', 'workspace_id', 'status']);
        });

        DB::statement("CREATE UNIQUE INDEX sequence_mailbox_requests_pending ON sequence_mailbox_requests (sequence_id, connected_account_id) WHERE status = 'pending'");
    }
};
