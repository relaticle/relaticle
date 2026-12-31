<?php

declare(strict_types=1);

namespace Relaticle\ImportWizard\Actions;

use App\Enums\WorkspaceCapability;
use App\Models\User;
use App\Models\Workspace;
use Exception;
use Relaticle\ImportWizard\Enums\ImportEntityType;
use Relaticle\ImportWizard\Exceptions\ImportFileException;
use Relaticle\ImportWizard\Models\Import;
use Relaticle\ImportWizard\Support\ImportFileLoader;

/**
 * Reads the rows of a file into a new import. What is wrong with the file comes back in the member's words.
 */
final readonly class LoadImportFile
{
    public function __construct(private ImportFileLoader $loader) {}

    public function execute(User $user, Workspace $workspace, ImportEntityType $type, string $path, string $name): Import
    {
        abort_unless($user->hasWorkspaceCapability($workspace->getKey(), WorkspaceCapability::DataImport), 403);

        try {
            return $this->loader->load($path, $name, $type, $workspace->getKey(), $user->getKey());
        } catch (ImportFileException $e) {
            throw $e;
        } catch (Exception $e) {
            report($e);

            throw new ImportFileException(__('Unable to process this file. Please check the format and try again.'), previous: $e);
        }
    }
}
