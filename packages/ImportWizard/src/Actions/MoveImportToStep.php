<?php

declare(strict_types=1);

namespace Relaticle\ImportWizard\Actions;

use App\Enums\WorkspaceCapability;
use App\Models\User;
use Relaticle\ImportWizard\Enums\ImportStatus;
use Relaticle\ImportWizard\Models\Import;

/**
 * Moves an import to another step of the wizard. Answers false when it was started meanwhile, in another tab for example.
 */
final readonly class MoveImportToStep
{
    public function execute(User $user, Import $import, ImportStatus $step): bool
    {
        abort_unless($user->hasWorkspaceCapability((string) $import->workspace_id, WorkspaceCapability::DataImport), 403);
        abort_if($step->isStarted(), 422);

        $moved = Import::query()
            ->whereKey($import->getKey())
            ->whereNotIn('status', ImportStatus::started())
            ->update(['status' => $step]);

        $import->refresh();

        return $moved === 1;
    }
}
