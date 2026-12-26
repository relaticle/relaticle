<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sequence_enrollments', function (Blueprint $table): void {
            $table->jsonb('baselines')->nullable();
            $table->jsonb('prepared')->nullable();
        });
    }
};
