<?php

declare(strict_types=1);

namespace Relaticle\ImportWizard\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Relaticle\ImportWizard\Attributes\OpenedImport;
use Relaticle\ImportWizard\Http\Requests\ImportPreviewRequest;
use Relaticle\ImportWizard\Http\ViewModels\ImportPreviewViewModel;
use Relaticle\ImportWizard\Models\Import;
use Relaticle\ImportWizard\Queries\ImportedLinksQuery;
use Relaticle\ImportWizard\Store\ImportStore;
use Relaticle\ImportWizard\Support\ColumnMapper;
use Relaticle\ImportWizard\Support\ColumnValidation;

final readonly class ImportPreviewController
{
    public function show(ImportPreviewRequest $request, #[OpenedImport] Import $import, ImportedLinksQuery $links, ColumnMapper $mapper, ColumnValidation $validation): JsonResponse
    {
        return response()->json(new ImportPreviewViewModel($import, ImportStore::forReadOrFail($import->id), $request->selection(), $links, $mapper, $validation));
    }
}
