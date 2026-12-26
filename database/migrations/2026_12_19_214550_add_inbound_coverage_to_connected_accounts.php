<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('connected_accounts', function (Blueprint $table): void {
            $table->timestamp('inbound_covered_at')->nullable();
            $table->string('inbound_gap_reason', 32)->nullable();
            $table->timestamp('inbound_gap_at')->nullable();
            $table->jsonb('inbound_gap_items')->nullable();
            $table->foreignUlid('inbound_checked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('inbound_checked_at')->nullable();
            $table->jsonb('inbound_checked_items')->nullable();
        });
    }
};
