<?php

declare(strict_types=1);

namespace Relaticle\ImportWizard\Http\Controllers;

use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Relaticle\ImportWizard\Actions\ChangeImportValue;
use Relaticle\ImportWizard\Actions\OpenImportReview;
use Relaticle\ImportWizard\Attributes\OpenedImport;
use Relaticle\ImportWizard\Enums\ValueChange;
use Relaticle\ImportWizard\Exceptions\ImportStoreException;
use Relaticle\ImportWizard\Http\Requests\ImportReviewRequest;
use Relaticle\ImportWizard\Http\ViewModels\ImportReviewViewModel;
use Relaticle\ImportWizard\Models\Import;
use Relaticle\ImportWizard\Queries\ReviewValuesQuery;
use Relaticle\ImportWizard\Store\ImportStore;

final readonly class ImportValueController
{
    public function update(ImportReviewRequest $request, #[CurrentUser] User $user, #[OpenedImport] Import $import, OpenImportReview $open, ChangeImportValue $change, ReviewValuesQuery $values): JsonResponse
    {
        $request->validate([
            'change' => ['required', Rule::enum(ValueChange::class)],
            'raw' => ['present', 'string'],
            'value' => ['nullable', 'string'],
        ]);

        $selection = $request->selection($import);
        $state = $open->execute($user, $import);

        try {
            $changed = $change->execute(
                $user,
                $import,
                $selection->column,
                $state,
                ValueChange::from($request->string('change')->toString()),
                (string) $request->input('raw'),
                (string) $request->input('value'),
            );
        } catch (ImportStoreException $e) {
            abort_if($e->isNotFound(), 404, __('Import session not found or expired.'));
            throw_unless($e->isLockTimeout(), $e);

            throw ValidationException::withMessages(['store' => __('import-wizard-new::store.busy')]);
        }

        return response()->json(new ImportReviewViewModel($import, ImportStore::forReadOrFail($import->id), $changed->state, $selection, $values));
    }
}
