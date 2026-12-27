<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

return new class extends Migration
{
    private const string WEB_LINK = '~://|\bwww\.|[\pL\pN-]\.\pL{2,}/\S~iu';

    public function up(): void
    {
        foreach (['workspaces' => 'Workspace', 'users' => 'Unknown User'] as $table => $replacement) {
            DB::table($table)->select(['id', 'name'])->eachById(function (stdClass $row) use ($table, $replacement): void {
                if (Str::isMatch(self::WEB_LINK, $row->name)) {
                    DB::table($table)->where('id', $row->id)->update(['name' => $replacement, 'updated_at' => now()]);
                }
            });
        }
    }
};
