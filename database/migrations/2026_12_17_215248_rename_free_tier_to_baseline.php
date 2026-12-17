<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\LaravelSettings\Support\SettingsCacheFactory;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('workspaces')->where('plan', 'free')->update(['plan' => 'baseline']);
        DB::statement("ALTER TABLE workspaces ALTER COLUMN plan SET DEFAULT 'baseline'");

        $updated = DB::table('settings')
            ->where('group', 'chat')
            ->where('name', 'models')
            ->whereJsonContains('payload', [['min_plan' => 'free']])
            ->update(['payload' => DB::raw(<<<'SQL'
                replace(payload::text, '"min_plan":"free"', '"min_plan":"baseline"')::json
                SQL)]);

        if ($updated > 0 && config('settings.cache.enabled')) {
            DB::afterCommit(static function (): void {
                resolve(SettingsCacheFactory::class)->build()->clear();
            });
        }
    }
};
