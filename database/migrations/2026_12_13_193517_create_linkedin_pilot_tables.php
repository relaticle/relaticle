<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('linkedin_approvals', function (Blueprint $table): void {
            $table->foreignUlid('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('person_id')->nullable()->constrained('people')->nullOnDelete();
            $table->string('participant');
            $table->string('evidence');
            $table->timestamp('approved_at');
            $table->timestamp('expires_at');
            $table->timestamp('withdrawn_at')->nullable();
            $table->char('email', 64);
            $table->char('name', 64)->nullable();
            $table->char('company', 64)->nullable();
            $table->unique(['workspace_id', 'person_id']);
            $table->index(['workspace_id', 'participant']);
        });

        Schema::create('linkedin_suppressions', function (Blueprint $table): void {
            $table->foreignUlid('workspace_id')->constrained()->cascadeOnDelete();
            $table->char('digest', 64);
            $table->primary(['workspace_id', 'digest']);
        });

        Schema::create('linkedin_usage', function (Blueprint $table): void {
            $table->foreignUlid('workspace_id')->constrained()->cascadeOnDelete();
            $table->date('month');
            $table->integer('attempts')->default(0);
            $table->date('spend_day');
            $table->bigInteger('spent_micro')->default(0);
            $table->primary(['workspace_id', 'month']);
        });
    }
};
