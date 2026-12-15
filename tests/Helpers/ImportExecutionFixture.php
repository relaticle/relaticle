<?php

declare(strict_types=1);

namespace Tests\Helpers;

use App\Models\CustomAttribute;
use App\Models\CustomAttributeValue;
use Relaticle\CustomAttributes\Data\CustomAttributeSettingsData;
use Relaticle\ImportWizard\Data\ColumnData;
use Relaticle\ImportWizard\Enums\ImportEntityType;
use Relaticle\ImportWizard\Enums\ImportStatus;
use Relaticle\ImportWizard\Jobs\ExecuteImportJob;
use Relaticle\ImportWizard\Models\Import;
use Relaticle\ImportWizard\Store\ImportStore;

final class ImportExecutionFixture
{
    /**
     * @param  list<string>  $headers
     * @param  list<array<string, mixed>>  $rows
     * @param  list<ColumnData>  $mappings
     * @return array{0: Import, 1: ImportStore}
     */
    public static function readyStore(
        object $context,
        array $headers,
        array $rows,
        array $mappings,
        ImportEntityType $entityType = ImportEntityType::People,
    ): array {
        $import = Import::factory()->create([
            'workspace_id' => (string) $context->workspace->id,
            'user_id' => (string) $context->user->id,
            'entity_type' => $entityType,
            'file_name' => 'test.csv',
            'status' => ImportStatus::Importing,
            'total_rows' => count($rows),
            'headers' => $headers,
            'column_mappings' => collect($mappings)->map(fn (ColumnData $mapping): array => $mapping->toArray())->all(),
        ]);

        $store = ImportStore::create($import->id);
        $store->query()->insert($rows);

        $context->import = $import;
        $store = self::publish($store);
        $context->store = $store;

        return [$import, $store];
    }

    public static function lockOwner(string $importId): string
    {
        return "execute:{$importId}:direct";
    }

    public static function publish(ImportStore $store): ImportStore
    {
        if (! ImportStore::isRemote()) {
            return $store;
        }

        $store->persist();
        $store->close();

        $published = ImportStore::forRead($store->id());

        assert($published instanceof ImportStore);

        return $published;
    }

    public static function freshStore(object $context): ImportStore
    {
        $store = ImportStore::forRead($context->import->id);

        assert($store instanceof ImportStore);

        return $store;
    }

    public static function run(object $context): void
    {
        $job = new ExecuteImportJob(
            importId: $context->import->id,
            workspaceId: (string) $context->workspace->id,
        );

        $job->handle();
    }

    /**
     * @param  array<string, mixed>  $raw
     * @param  array{
     *     corrections?: string|null,
     *     skipped?: string|null,
     *     match_action?: string|null,
     *     matched_id?: string|null,
     *     relationships?: string|null
     * }  $overrides
     * @return array{
     *     row_number: int,
     *     raw_data: string|false,
     *     validation: null,
     *     corrections: string|null,
     *     skipped: string|null,
     *     match_action: string|null,
     *     matched_id: string|null,
     *     relationships: string|null
     * }
     */
    public static function row(int $number, array $raw, array $overrides = []): array
    {
        return array_merge([
            'row_number' => $number,
            'raw_data' => json_encode($raw),
            'validation' => null,
            'corrections' => null,
            'skipped' => null,
            'match_action' => null,
            'matched_id' => null,
            'relationships' => null,
        ], $overrides);
    }

    /**
     * @param  list<string>  $options
     */
    public static function customAttribute(
        object $context,
        string $code,
        string $type,
        string $entityType = 'people',
        array $options = [],
    ): CustomAttribute {
        $customAttribute = CustomAttribute::forceCreate([
            'tenant_id' => $context->workspace->id,
            'code' => $code,
            'name' => ucfirst(str_replace('_', ' ', $code)),
            'type' => $type,
            'entity_type' => $entityType,
            'sort_order' => 1,
            'active' => true,
            'system_defined' => false,
            'settings' => new CustomAttributeSettingsData,
        ]);

        foreach ($options as $index => $optionName) {
            $customAttribute->options()->forceCreate([
                'custom_attribute_id' => $customAttribute->id,
                'tenant_id' => $context->workspace->id,
                'name' => $optionName,
                'sort_order' => $index + 1,
            ]);
        }

        return $customAttribute->fresh();
    }

    public static function customAttributeValue(
        object $context,
        string $entityId,
        string $customAttributeId,
    ): ?CustomAttributeValue {
        return CustomAttributeValue::query()
            ->withoutGlobalScopes()
            ->where('tenant_id', $context->workspace->id)
            ->where('entity_id', $entityId)
            ->where('custom_attribute_id', $customAttributeId)
            ->first();
    }
}
