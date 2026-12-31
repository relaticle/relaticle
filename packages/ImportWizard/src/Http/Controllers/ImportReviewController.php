<?php

declare(strict_types=1);

namespace Relaticle\ImportWizard\Http\Controllers;

use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Relaticle\ImportWizard\Actions\OpenImportReview;
use Relaticle\ImportWizard\Attributes\OpenedImport;
use Relaticle\ImportWizard\Http\Requests\ImportReviewRequest;
use Relaticle\ImportWizard\Http\ViewModels\ImportReviewViewModel;
use Relaticle\ImportWizard\Models\Import;
use Relaticle\ImportWizard\Queries\ReviewValuesQuery;
use Relaticle\ImportWizard\Store\ImportStore;

final readonly class ImportReviewController
{
    public function show(ImportReviewRequest $request, #[CurrentUser] User $user, #[OpenedImport] Import $import, OpenImportReview $open, ReviewValuesQuery $values): JsonResponse
    {
        $state = $open->execute($user, $import);

        return response()->json(new ImportReviewViewModel($import, ImportStore::forReadOrFail($import->id), $state, $request->selection($import), $values));
    }
}
