<?php

declare(strict_types=1);

namespace Relaticle\ImportWizard\Http\Controllers;

use App\Attributes\ActiveWorkspace;
use App\Models\User;
use App\Models\Workspace;
use App\Web\Records\Enums\RecordPage;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Relaticle\ImportWizard\Actions\LoadImportFile;
use Relaticle\ImportWizard\Enums\ImportEntityType;
use Relaticle\ImportWizard\Exceptions\ImportFileException;
use Relaticle\ImportWizard\Http\Requests\ImportFileRequest;
use Relaticle\ImportWizard\Http\ViewModels\ImportFileViewModel;

final readonly class ImportFileController
{
    public function store(ImportFileRequest $request, #[RouteParameter('records')] RecordPage $records, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, LoadImportFile $load): JsonResponse
    {
        $file = $request->csv();

        try {
            $import = $load->execute($user, $workspace, ImportEntityType::of($records->entity()), $file->path(), $file->getClientOriginalName());
        } catch (ImportFileException $e) {
            throw ValidationException::withMessages(['file' => $e->getMessage()]);
        }

        return response()->json(new ImportFileViewModel($import, (int) $file->getSize()), 201);
    }
}
