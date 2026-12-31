<?php

declare(strict_types=1);

namespace Relaticle\ImportWizard\Actions;

use App\Models\User;
use Relaticle\ImportWizard\Data\ColumnData;
use Relaticle\ImportWizard\Enums\ImportStatus;
use Relaticle\ImportWizard\Models\Import;
use Relaticle\ImportWizard\Support\ColumnMapper;

/**
 * Keeps the mapping and goes on to the review.
 */
final readonly class SaveColumnMappings
{
    public function __construct(private ColumnMapper $mapper, private MoveImportToStep $move) {}

    /**
     * @param  array<array-key, array<string, mixed>>  $columns
     */
    public function execute(User $user, Import $import, array $columns): bool
    {
        abort_unless($this->mapper->missingRequired($import, $columns)->isEmpty(), 422);

        if (! $this->move->execute($user, $import, ImportStatus::Reviewing)) {
            return false;
        }

        $import->setColumnMappings(array_values(array_map(ColumnData::from(...), $columns)));

        return true;
    }
}
