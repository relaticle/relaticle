<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Console\Upgrade\Steps;

use Illuminate\Console\Command;
use Relaticle\CustomAttributes\Console\Upgrade\UpgradeStep;
use Relaticle\CustomAttributes\Console\Upgrade\UpgradeStepResult;
use Relaticle\CustomAttributes\CustomAttributes;
use Throwable;

/**
 * Base class for migrating field values from single string format (v2) to array format (v3).
 */
abstract class MigrateStringToJsonFormatStep implements UpgradeStep
{
    abstract protected function fieldType(): string;

    abstract protected function fieldTypeLabel(): string;

    public function name(): string
    {
        return sprintf('Migrate %s Format', $this->fieldTypeLabel());
    }

    public function description(): string
    {
        return sprintf('Convert %s field values from single string to array format', $this->fieldType());
    }

    public function execute(bool $dryRun, Command $command): UpgradeStepResult
    {
        $customAttributeModel = CustomAttributes::newCustomAttributeModel();
        $customAttributeValueModel = CustomAttributes::newValueModel();
        $fieldType = $this->fieldType();

        $fields = $customAttributeModel::query()
            ->withoutGlobalScopes()
            ->where('type', $fieldType)
            ->get();

        if ($fields->isEmpty()) {
            return UpgradeStepResult::skipped(sprintf('No %s fields found', $fieldType));
        }

        $valuesToMigrate = $customAttributeValueModel::query()
            ->withoutGlobalScopes()
            ->whereIn('custom_attribute_id', $fields->pluck('id'))
            ->whereNotNull('string_value')
            ->where('string_value', '!=', '')
            ->whereNull('json_value')
            ->get();

        if ($valuesToMigrate->isEmpty()) {
            return UpgradeStepResult::skipped(sprintf('No legacy %s values found', $fieldType));
        }

        $command->line(sprintf('  Found %d %s value(s) to migrate', $valuesToMigrate->count(), $fieldType));

        if ($dryRun) {
            return UpgradeStepResult::success($valuesToMigrate->count());
        }

        $migrated = 0;
        $failed = 0;
        $errors = [];

        foreach ($valuesToMigrate as $value) {
            try {
                $originalValue = $value->string_value;

                $value->json_value = [$originalValue];
                $value->string_value = null;
                $value->save();

                $migrated++;
            } catch (Throwable $e) {
                $command->line(sprintf('  <error>✗</error> Value ID %s: %s', $value->id, $e->getMessage()));
                $errors[] = sprintf('Value ID %s: %s', $value->id, $e->getMessage());
                $failed++;
            }
        }

        $command->line(sprintf('  <info>✓</info> Migrated %d %s value(s)', $migrated, $fieldType));

        return new UpgradeStepResult(
            success: $failed === 0,
            itemsProcessed: $migrated,
            itemsFailed: $failed,
            errors: $errors,
        );
    }
}
