<?php

declare(strict_types=1);

namespace Relaticle\ImportWizard\Actions;

use App\Enums\WorkspaceCapability;
use App\Models\User;
use Relaticle\ImportWizard\Data\ValidationState;
use Relaticle\ImportWizard\Models\Import;
use Relaticle\ImportWizard\Support\ColumnValidation;

final readonly class RetryImportValidation
{
    public function __construct(private ColumnValidation $validation) {}

    public function execute(User $user, Import $import, ValidationState $state): ValidationState
    {
        abort_unless($user->hasWorkspaceCapability((string) $import->workspace_id, WorkspaceCapability::DataImport), 403);
        $import->ensureNotStarted();

        return $state->isLocked()
            ? $this->validation->start($import)
            : $this->validation->restartFailed($import, $state);
    }
}
