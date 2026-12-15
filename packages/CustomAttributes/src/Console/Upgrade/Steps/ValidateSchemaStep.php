<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Console\Upgrade\Steps;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;
use Relaticle\CustomAttributes\Console\Upgrade\UpgradeStep;
use Relaticle\CustomAttributes\Console\Upgrade\UpgradeStepResult;

/**
 * Validates database schema compatibility for v3.
 */
final class ValidateSchemaStep implements UpgradeStep
{
    /** @var array<string, list<string>> */
    private const array REQUIRED_COLUMNS = [
        'custom_attributes' => [
            'id', 'entity_type', 'name', 'code', 'type',
            'settings', 'sort_order',
        ],
        'custom_attribute_values' => [
            'id', 'entity_type', 'entity_id', 'custom_attribute_id',
            'string_value', 'text_value', 'integer_value', 'float_value',
            'json_value', 'boolean_value', 'date_value', 'datetime_value',
        ],
        'custom_attribute_options' => [
            'id', 'custom_attribute_id', 'name', 'settings', 'sort_order',
        ],
    ];

    public function name(): string
    {
        return 'Validate Schema';
    }

    public function description(): string
    {
        return 'Verify database schema compatibility for v3';
    }

    public function execute(bool $dryRun, Command $command): UpgradeStepResult
    {
        $errors = [];
        $validated = 0;

        foreach (self::REQUIRED_COLUMNS as $tableKey => $requiredColumns) {
            $tableName = config('custom-attributes.database.table_names.'.$tableKey, $tableKey);

            if (! Schema::hasTable($tableName)) {
                $errors[] = sprintf("Table '%s' does not exist", $tableName);
                $command->line(sprintf('  <error>✗</error> Table %s: MISSING', $tableName));

                continue;
            }

            $missingColumns = [];
            foreach ($requiredColumns as $column) {
                if (! Schema::hasColumn($tableName, $column)) {
                    $missingColumns[] = $column;
                }
            }

            if ($missingColumns !== []) {
                $errors[] = sprintf("Table '%s' is missing columns: ", $tableName).implode(', ', $missingColumns);
                $command->line(sprintf(
                    '  <error>✗</error> Table %s: missing columns (%s)',
                    $tableName,
                    implode(', ', $missingColumns)
                ));
            } else {
                $command->line(sprintf('  <info>✓</info> Table %s: OK', $tableName));
                $validated++;
            }
        }

        if ($errors !== []) {
            return new UpgradeStepResult(
                success: false,
                itemsProcessed: $validated,
                itemsFailed: count($errors),
                errors: $errors,
            );
        }

        return new UpgradeStepResult(
            success: true,
            itemsProcessed: $validated,
        );
    }
}
