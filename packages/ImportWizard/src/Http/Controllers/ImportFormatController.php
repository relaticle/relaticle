<?php

declare(strict_types=1);

namespace Relaticle\ImportWizard\Http\Controllers;

use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\Rule;
use Relaticle\ImportWizard\Actions\ChangeColumnFormat;
use Relaticle\ImportWizard\Actions\OpenImportReview;
use Relaticle\ImportWizard\Attributes\OpenedImport;
use Relaticle\ImportWizard\Enums\DateFormat;
use Relaticle\ImportWizard\Enums\NumberFormat;
use Relaticle\ImportWizard\Http\Requests\ImportReviewRequest;
use Relaticle\ImportWizard\Http\ViewModels\ImportReviewViewModel;
use Relaticle\ImportWizard\Models\Import;
use Relaticle\ImportWizard\Queries\ReviewValuesQuery;
use Relaticle\ImportWizard\Store\ImportStore;

final readonly class ImportFormatController
{
    public function update(ImportReviewRequest $request, #[CurrentUser] User $user, #[OpenedImport] Import $import, OpenImportReview $open, ChangeColumnFormat $change, ReviewValuesQuery $values): JsonResponse
    {
        $column = $request->selection($import)->column;
        $formats = $column->getType()->isFloat() ? NumberFormat::class : DateFormat::class;
        $request->validate(['format' => ['required', Rule::enum($formats)]]);

        $state = $change->execute($user, $import, $column, $open->execute($user, $import), $formats::from($request->string('format')->toString()));

        return response()->json(new ImportReviewViewModel($import, ImportStore::forReadOrFail($import->id), $state, $request->selection($import), $values));
    }
}
