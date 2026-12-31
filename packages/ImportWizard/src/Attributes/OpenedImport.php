<?php

declare(strict_types=1);

namespace Relaticle\ImportWizard\Attributes;

use App\Enums\WorkspaceCapability;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use Attribute;
use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\Container\ContextualAttribute;
use Illuminate\Http\Request;
use Relaticle\ImportWizard\Models\Import;

/**
 * The import the address names. A member who may not import gets a 403, and an import of another workspace is a 404.
 */
#[Attribute(Attribute::TARGET_PARAMETER)]
final readonly class OpenedImport implements ContextualAttribute
{
    public static function resolve(self $attribute, Container $container): Import
    {
        $request = $container->make(Request::class);
        $workspace = $container->make(CurrentWorkspace::class)->get();
        $user = $request->user();

        abort_unless($workspace instanceof Workspace, 404);
        abort_unless($user instanceof User && $user->hasWorkspaceCapability($workspace->getKey(), WorkspaceCapability::DataImport), 403);

        $import = $request->route('import');
        abort_unless($import instanceof Import && $import->workspace_id === $workspace->getKey(), 404);

        return $import;
    }
}
