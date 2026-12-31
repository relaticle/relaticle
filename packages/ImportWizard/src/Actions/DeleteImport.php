<?php

declare(strict_types=1);

namespace Relaticle\ImportWizard\Actions;

use App\Enums\WorkspaceCapability;
use App\Models\User;
use Relaticle\ImportWizard\Enums\ImportStatus;
use Relaticle\ImportWizard\Models\Import;
use Relaticle\ImportWizard\Store\ImportStore;

/**
 * Throws a file away that was not imported. A started import stays, because the history lists it and its job still writes.
 */
final readonly class DeleteImport
{
    public function execute(User $user, Import $import): bool
    {
        abort_unless($user->hasWorkspaceCapability((string) $import->workspace_id, WorkspaceCapability::DataImport), 403);

        $deleted = Import::query()
            ->whereKey($import->getKey())
            ->whereNotIn('status', ImportStatus::started())
            ->delete();

        if ($deleted === 0) {
            return false;
        }

        ImportStore::delete($import->id);

        return true;
    }
}
