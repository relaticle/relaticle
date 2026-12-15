<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('doc_feedback', function (Blueprint $table): void {
            $table->id();
            $table->string('path', 120);
            $table->string('locale', 5);
            $table->boolean('helpful');
            $table->string('comment', 500)->nullable();
            $table->timestamp('created_at');

            $table->index(['path', 'created_at']);
        });
    }
};
