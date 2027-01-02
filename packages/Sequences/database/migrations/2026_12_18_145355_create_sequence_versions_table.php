<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sequence_versions', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('sequence_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('publisher_id')->nullable()->constrained('users')->nullOnDelete();
            $table->integer('ordinal');
            $table->jsonb('definition');
            $table->timestamps();

            $table->unique(['sequence_id', 'ordinal']);
            $table->index(['workspace_id', 'sequence_id']);
        });

        Schema::table('sequences', function (Blueprint $table): void {
            $table->foreignUlid('published_version_id')->nullable()->constrained('sequence_versions');
            $table->boolean('enabled')->default(false);
        });
    }
};
