<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** @var list<string> */
    private const array ENTITY_TYPES = ['company', 'people', 'opportunity', 'task', 'note'];

    // EntityManager caches one registry per panel, and a cached one still names the removed CUSTOM_FIELDS feature case.
    /** @var list<string> */
    private const array REGISTRY_KEYS = ['app', 'sysadmin', 'no-panel'];

    public function up(): void
    {
        foreach (self::REGISTRY_KEYS as $panel) {
            Cache::forget("custom_attributes_entities:{$panel}");
        }

        DB::table('workspaces')->select('id')->eachById(function (object $workspace): void {
            foreach (self::ENTITY_TYPES as $entityType) {
                Cache::forget("custom_attributes_schema_{$workspace->id}_{$entityType}");
                Cache::forget("custom_attributes_filter_schema_{$workspace->id}_{$entityType}");
            }
        });
    }
};
