<?php

declare(strict_types=1);

namespace Relaticle\ImportWizard\Http\Controllers;

use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Relaticle\ImportWizard\Actions\OpenImportReview;
use Relaticle\ImportWizard\Actions\RetryImportValidation;
use Relaticle\ImportWizard\Attributes\OpenedImport;
use Relaticle\ImportWizard\Http\Requests\ImportReviewRequest;
use Relaticle\ImportWizard\Http\ViewModels\ImportReviewViewModel;
use Relaticle\ImportWizard\Models\Import;
use Relaticle\ImportWizard\Queries\ReviewValuesQuery;
use Relaticle\ImportWizard\Store\ImportStore;

final readonly class ImportValidationController
{
    /** Runs the checks again that failed. */
    public function store(ImportReviewRequest $request, #[CurrentUser] User $user, #[OpenedImport] Import $import, OpenImportReview $open, RetryImportValidation $retry, ReviewValuesQuery $values): JsonResponse
    {
        $state = $open->execute($user, $import);

        if ($state->failed !== []) {
            $state = $retry->execute($user, $import, $state);
        }

        return response()->json(new ImportReviewViewModel($import, ImportStore::forReadOrFail($import->id), $state, $request->selection($import), $values));
    }
}
