<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('doc_agent_hits', function (Blueprint $table): void {
            $table->date('day');
            $table->string('path', 255);
            $table->string('agent', 40);
            $table->string('format', 8);
            $table->unsignedInteger('hits');

            $table->primary(['day', 'path', 'agent', 'format']);
        });
    }
};
