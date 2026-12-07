<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('doc_search_gaps', function (Blueprint $table): void {
            $table->id();
            $table->string('query', 100);
            $table->string('source', 8);
            $table->string('locale', 5);
            $table->timestamp('created_at');

            $table->index('created_at');
        });
    }
};
