<?php

declare(strict_types=1);

namespace App\Actions\CustomFields;

use App\Models\CustomField;
use App\Models\CustomFieldOption;
use App\Models\CustomFieldValue;
use App\Support\ActivityLog\CustomFieldChangeLog;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Facades\DB;

final readonly class ClearOptionValues
{
    private const int CLEAR_CHUNK = 1000;

    public function __construct(private CustomFieldChangeLog $changeLog) {}

    public function execute(CustomField $field, CustomFieldOption $option): void
    {
        $optionId = (string) $option->getKey();
        $column = $field->getValueColumn();

        CustomFieldValue::query()
            ->holdingOption($field, $optionId)
            ->with(['entity' => function (MorphTo $entity): void {
                $entity->withTrashed();
            }])
            ->chunkById(self::CLEAR_CHUNK, function (EloquentCollection $values) use ($field, $column, $optionId): void {
                $cleared = $this->clearColumn(array_values($values->modelKeys()), $column, $optionId);

                $this->changeLog->recordMany($field, $values
                    ->filter(fn (CustomFieldValue $value): bool => in_array((string) $value->getKey(), $cleared, true))
                    ->map(fn (CustomFieldValue $value): ?array => $this->clearedChange($value, $column, $optionId))
                    ->filter()
                    ->all());
            });
    }

    /**
     * @return ?array{0: Model, 1: mixed, 2: mixed}
     */
    private function clearedChange(CustomFieldValue $value, string $column, string $optionId): ?array
    {
        $entity = $value->ownRecord();

        if (! $entity instanceof Model) {
            return null;
        }

        return $column === 'json_value'
            ? [$entity, $value->json_value, collect($value->json_value)->reject(fn (mixed $id): bool => (string) $id === $optionId)->values()]
            : [$entity, $value->getAttribute($column), null];
    }

    /**
     * @param  list<mixed>  $valueIds
     * @return list<string>
     */
    private function clearColumn(array $valueIds, string $column, string $optionId): array
    {
        $table = (new CustomFieldValue)->getTable();
        $marks = implode(',', array_fill(0, count($valueIds), '?'));

        $rows = $column === 'json_value'
            ? DB::select(
                "update {$table} set json_value = case json_typeof(json_value) when 'array' then coalesce((select json_agg(element) from json_array_elements(json_value) as element where element #>> '{}' <> ?), '[]'::json) else '[]'::json end where id in ({$marks}) and json_value::jsonb @> ?::jsonb returning id",
                [$optionId, ...$valueIds, json_encode($optionId)],
            )
            : DB::select("update {$table} set {$column} = null where id in ({$marks}) and {$column} = ? returning id", [...$valueIds, $optionId]);

        return array_values(array_map(fn (object $row): string => (string) data_get($row, 'id'), $rows));
    }
}
