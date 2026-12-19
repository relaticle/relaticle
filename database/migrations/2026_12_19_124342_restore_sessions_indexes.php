<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasIndex('sessions', ['id'], 'primary')) {
            Schema::table('sessions', function (Blueprint $table): void {
                $table->primary('id');
            });
        }

        if (! Schema::hasIndex('sessions', ['user_id'])) {
            Schema::table('sessions', function (Blueprint $table): void {
                $table->index('user_id');
            });
        }

        if (! Schema::hasIndex('sessions', ['last_activity'])) {
            Schema::table('sessions', function (Blueprint $table): void {
                $table->index('last_activity');
            });
        }
    }
};
