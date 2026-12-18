<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('enrichments')->whereIn('status', ['pending', 'review', 'dismissed'])->update(['status' => 'expired']);

        Schema::table('enrichments', function (Blueprint $table): void {
            $table->dropColumn(['candidates', 'dismissed']);
        });
    }
};
