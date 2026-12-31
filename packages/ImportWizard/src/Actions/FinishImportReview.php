<?php

declare(strict_types=1);

namespace Relaticle\ImportWizard\Actions;

use App\Models\User;
use Relaticle\ImportWizard\Data\ValidationState;
use Relaticle\ImportWizard\Enums\ImportStatus;
use Relaticle\ImportWizard\Models\Import;
use Relaticle\ImportWizard\Support\ColumnValidation;

/**
 * Goes on to the preview. Answers false while a column is still checked, or when a check failed.
 */
final readonly class FinishImportReview
{
    public function __construct(private ColumnValidation $validation, private MoveImportToStep $move) {}

    public function execute(User $user, Import $import, ValidationState $state): bool
    {
        if (! $state->allowsPreview() || ! $this->move->execute($user, $import, ImportStatus::Previewing)) {
            return false;
        }

        if (isset($state->batchIds[ValidationState::MATCHES])) {
            $this->validation->rememberMatches($import, $state->batchIds[ValidationState::MATCHES]);
        }

        return true;
    }
}
