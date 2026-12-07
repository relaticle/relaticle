<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('self_hosted_pings', function (Blueprint $table): void {
            $table->uuid('instance_id');
            $table->date('date');
            $table->string('version', 32);

            $table->primary(['instance_id', 'date']);
            $table->index('date');
        });
    }
};
