<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('custom_attribute_values', function (Blueprint $table): void {
            $table->float('confidence')->nullable();
            $table->text('reasoning')->nullable();
            $table->jsonb('citations')->nullable();
        });
    }
};
