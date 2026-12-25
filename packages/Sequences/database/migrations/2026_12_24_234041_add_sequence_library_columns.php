<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sequences', function (Blueprint $table): void {
            $table->text('description')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->string('access')->default('edit');
        });

        Schema::create('sequence_members', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('sequence_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('user_id')->constrained()->cascadeOnDelete();
            $table->string('access');
            $table->timestamps();
            $table->unique(['sequence_id', 'user_id']);
            $table->index(['workspace_id', 'user_id']);
        });
    }
};
