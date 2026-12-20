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
        Schema::create('sequence_suppressions', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('address');
            $table->string('reason', 32);
            $table->string('event_id');
            $table->ulid('recorded_by')->nullable();
            $table->timestamp('created_at');
            $table->ulid('lifted_by')->nullable();
            $table->timestamp('lifted_at')->nullable();
            $table->index(['workspace_id', 'created_at']);
        });

        DB::statement('CREATE UNIQUE INDEX sequence_suppressions_live_address ON sequence_suppressions (workspace_id, address) WHERE lifted_at IS NULL');
    }
};
