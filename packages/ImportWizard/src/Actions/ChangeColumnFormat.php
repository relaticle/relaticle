<?php

declare(strict_types=1);

namespace Relaticle\ImportWizard\Actions;

use App\Enums\WorkspaceCapability;
use App\Models\User;
use Relaticle\ImportWizard\Data\ColumnData;
use Relaticle\ImportWizard\Data\ValidationState;
use Relaticle\ImportWizard\Enums\DateFormat;
use Relaticle\ImportWizard\Enums\NumberFormat;
use Relaticle\ImportWizard\Models\Import;
use Relaticle\ImportWizard\Support\ColumnValidation;

/**
 * Reads the dates or numbers of a column in another format, and checks the column again.
 */
final readonly class ChangeColumnFormat
{
    public function __construct(private ColumnValidation $validation) {}

    public function execute(User $user, Import $import, ColumnData $column, ValidationState $state, DateFormat|NumberFormat $format): ValidationState
    {
        abort_unless($user->hasWorkspaceCapability((string) $import->workspace_id, WorkspaceCapability::DataImport), 403);
        $import->ensureNotStarted();

        if ($format === ($format instanceof DateFormat ? $column->dateFormat : $column->numberFormat)) {
            return $state;
        }

        $changed = $format instanceof DateFormat ? $column->withDateFormat($format) : $column->withNumberFormat($format);
        $import->updateColumnMapping($column->source, $changed);

        return $this->validation->startColumn($import, $state, $changed);
    }
}
