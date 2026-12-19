<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const string EVENT = 'custom_attribute_changes';

    private const array AUTOMATIC_SOURCES = ['enrichment', 'ai'];

    public function up(): void
    {
        Schema::table('custom_attribute_values', function (Blueprint $table): void {
            $table->timestamp('cleared_at')->nullable();
        });

        // A member clear is the latest change of a value in the change log, to nothing, by anyone but enrichment or autofill.
        DB::table('activity_log')
            ->select(['id', 'workspace_id', 'subject_type', 'subject_id', 'properties', 'created_at'])
            ->where('event', self::EVENT)
            ->whereRaw("(properties::jsonb -> ?) @> '[{\"new\": {\"value\": null}}]'::jsonb", [self::EVENT])
            ->where(fn (Builder $source): Builder => $source
                ->whereRaw("properties::jsonb ->> 'source' is null")
                ->orWhereRaw("properties::jsonb ->> 'source' not in (?, ?)", self::AUTOMATIC_SOURCES))
            ->eachById(function (object $activity): void {
                $changes = json_decode((string) $activity->properties, true)[self::EVENT] ?? [];
                foreach (is_array($changes) ? $changes : [] as $change) {
                    if (is_array($change) && ($change['type'] ?? null) !== 'relation' && is_string($change['code'] ?? null)
                        && ($change['new']['value'] ?? null) === null) {
                        $this->stamp($activity, $change['code']);
                    }
                }
            });
    }

    private function stamp(object $activity, string $code): void
    {
        $changedLater = DB::table('activity_log')
            ->where('workspace_id', $activity->workspace_id)
            ->where('subject_type', $activity->subject_type)
            ->where('subject_id', $activity->subject_id)
            ->where('event', self::EVENT)
            ->where('id', '>', $activity->id)
            ->whereJsonContains('properties->'.self::EVENT, [['code' => $code]])
            ->exists();
        if ($changedLater) {
            return;
        }

        DB::table('custom_attribute_values')
            ->where('tenant_id', $activity->workspace_id)
            ->where('entity_type', $activity->subject_type)
            ->where('entity_id', $activity->subject_id)
            ->whereNull('cleared_at')
            ->whereIn('custom_attribute_id', DB::table('custom_attributes')
                ->select('id')
                ->where('tenant_id', $activity->workspace_id)
                ->where('entity_type', $activity->subject_type)
                ->where('code', $code))
            ->update(['cleared_at' => $activity->created_at]);
    }
};
