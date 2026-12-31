<?php

declare(strict_types=1);

namespace Relaticle\ImportWizard\Actions;

use App\Enums\WorkspaceCapability;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Lang;
use Relaticle\ImportWizard\Data\ChangedValue;
use Relaticle\ImportWizard\Data\ColumnData;
use Relaticle\ImportWizard\Data\ValidationState;
use Relaticle\ImportWizard\Enums\DateFormat;
use Relaticle\ImportWizard\Enums\ValueChange;
use Relaticle\ImportWizard\Models\Import;
use Relaticle\ImportWizard\Store\ImportStore;
use Relaticle\ImportWizard\Support\ColumnValidation;
use Relaticle\ImportWizard\Support\EntityLinkValidator;
use Relaticle\ImportWizard\Support\Validation\ColumnValidator;

/**
 * Changes one value of a column in every row that holds it. An empty correction skips the value.
 */
final readonly class ChangeImportValue
{
    public function __construct(private ColumnValidation $validation) {}

    public function execute(User $user, Import $import, ColumnData $column, ValidationState $state, ValueChange $change, string $rawValue, string $newValue = ''): ChangedValue
    {
        abort_unless($user->hasWorkspaceCapability((string) $import->workspace_id, WorkspaceCapability::DataImport), 403);
        $import->ensureNotStarted();

        if ($change === ValueChange::Correct && blank($newValue)) {
            $change = ValueChange::Skip;
        }

        $path = "$.{$column->source}";
        $error = $change === ValueChange::Correct
            ? $this->error($import, $column, $newValue, isCorrection: true)
            : $this->error($import, $column, $rawValue);

        ImportStore::withWriteLock($import->id, function (ImportStore $store) use ($change, $path, $rawValue, $newValue, $error): void {
            $this->write($store->connection(), $change, $path, $rawValue, $newValue);

            if ($change !== ValueChange::Restore) {
                $this->writeError($store->connection(), $path, $rawValue, $error);
            }
        }, (int) config('import-wizard.store.lock.wait.web'));

        // The rows of a link carry the record they found, and only the check of the whole column finds it again.
        return new ChangedValue($error, $column->isEntityLinkMapping() ? $this->validation->startColumn($import, $state, $column) : $state);
    }

    private function error(Import $import, ColumnData $column, string $value, bool $isCorrection = false): ?string
    {
        if ($column->isEntityLinkMapping()) {
            return new EntityLinkValidator($import->workspace_id)->validateFromColumn($column, $import->getImporter(), $value);
        }

        if ($isCorrection && $column->getType()->isDateOrDateTime()) {
            return DateFormat::ISO->parse($value, $column->getType()->isTimestamp()) instanceof CarbonImmutable
                ? null
                : Lang::string('import-wizard-new::validation.invalid_date_format');
        }

        return (new ColumnValidator)->validate($column, $value)?->toStorageFormat();
    }

    private function write(Connection $rows, ValueChange $change, string $path, string $rawValue, string $newValue): void
    {
        [$set, $bindings] = match ($change) {
            ValueChange::Correct => ["corrections = json_set(COALESCE(corrections, '{}'), ?, ?)", [$path, $newValue]],
            ValueChange::Undo => ['corrections = json_remove(corrections, ?)', [$path]],
            ValueChange::Skip => ["skipped = json_set(COALESCE(skipped, '{}'), ?, json('true')), corrections = json_remove(corrections, ?)", [$path, $path]],
            ValueChange::Restore => ['skipped = json_remove(skipped, ?)', [$path]],
        };

        $rows->statement("UPDATE import_rows SET {$set} WHERE json_extract(raw_data, ?) = ?", [...$bindings, $path, $rawValue]);
    }

    private function writeError(Connection $rows, string $path, string $rawValue, ?string $error): void
    {
        [$set, $bindings] = $error === null
            ? ['validation = json_remove(validation, ?)', [$path]]
            : ["validation = json_set(COALESCE(validation, '{}'), ?, ?)", [$path, $error]];

        $rows->statement("UPDATE import_rows SET {$set} WHERE json_extract(raw_data, ?) = ?", [...$bindings, $path, $rawValue]);
    }
}
