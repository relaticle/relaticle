<?php

declare(strict_types=1);

namespace Relaticle\ImportWizard\Http\Controllers;

use App\Attributes\ActiveWorkspace;
use App\Enums\WorkspaceCapability;
use App\Models\User;
use App\Models\Workspace;
use App\Web\Records\Enums\RecordPage;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Relaticle\ImportWizard\Actions\DeleteImport;
use Relaticle\ImportWizard\Attributes\OpenedImport;
use Relaticle\ImportWizard\Enums\ImportEntityType;
use Relaticle\ImportWizard\Http\Support\ImportAddress;
use Relaticle\ImportWizard\Http\ViewModels\ImportViewModel;
use Relaticle\ImportWizard\Models\Import;

final readonly class ImportController
{
    public function show(Request $request, #[RouteParameter('records')] RecordPage $records, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace): Response
    {
        abort_unless($user->hasWorkspaceCapability($workspace->getKey(), WorkspaceCapability::DataImport), 403);

        $import = Import::query()
            ->forWorkspace($workspace->getKey())
            ->where('entity_type', ImportEntityType::of($records->entity()))
            ->find($request->string('import')->toString());

        return Inertia::render('Imports/Wizard', new ImportViewModel($records, $user, $workspace, $import));
    }

    public function destroy(#[CurrentUser] User $user, #[OpenedImport] Import $import, DeleteImport $delete): RedirectResponse
    {
        return redirect()->to($delete->execute($user, $import) ? ImportAddress::start($import->entity_type) : ImportAddress::of($import), 303);
    }
}
