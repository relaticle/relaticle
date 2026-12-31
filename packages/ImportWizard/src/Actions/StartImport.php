<?php

declare(strict_types=1);

namespace Relaticle\ImportWizard\Actions;

use App\Enums\WorkspaceCapability;
use App\Models\User;
use Illuminate\Support\Facades\Bus;
use Relaticle\ImportWizard\Jobs\ExecuteImportJob;
use Relaticle\ImportWizard\Models\Import;
use Relaticle\ImportWizard\Store\ImportStore;
use Relaticle\ImportWizard\Support\ColumnValidation;

/**
 * Writes the rows as records. Answers the batch, or null when the import runs already or a row has no decision yet.
 */
final readonly class StartImport
{
    public function __construct(private ColumnValidation $validation) {}

    public function execute(User $user, Import $import): ?string
    {
        abort_unless($user->hasWorkspaceCapability((string) $import->workspace_id, WorkspaceCapability::DataImport), 403);

        $store = ImportStore::forRead($import->id);
        abort_unless($store instanceof ImportStore, 404, __('Import session not found or expired.'));

        if ($this->validation->runningMatches($import) !== null || $store->query()->whereNull('match_action')->exists()) {
            return null;
        }

        if (! $import->transitionToImporting()) {
            return null;
        }

        return Bus::batch([new ExecuteImportJob(importId: $import->id, workspaceId: $import->workspace_id)])
            ->onQueue('imports')
            ->dispatch()
            ->id;
    }
}
