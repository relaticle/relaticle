<?php

declare(strict_types=1);

namespace Relaticle\ImportWizard\Http\Controllers;

use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Relaticle\ImportWizard\Actions\FinishImportReview;
use Relaticle\ImportWizard\Actions\MoveImportToStep;
use Relaticle\ImportWizard\Actions\OpenImportReview;
use Relaticle\ImportWizard\Attributes\OpenedImport;
use Relaticle\ImportWizard\Enums\ImportStatus;
use Relaticle\ImportWizard\Http\Support\ImportAddress;
use Relaticle\ImportWizard\Models\Import;

final readonly class ImportStepController
{
    /** The page shows the step the import is on, so a tab that was left behind catches up. */
    public function update(Request $request, #[CurrentUser] User $user, #[OpenedImport] Import $import, MoveImportToStep $move, OpenImportReview $open, FinishImportReview $finish): RedirectResponse
    {
        if (! $import->status->isStarted()) {
            $request->validate(['step' => ['required', Rule::enum(ImportStatus::class)->only($import->status->reachable())]]);
            $step = ImportStatus::from($request->string('step')->toString());

            if ($step === ImportStatus::Previewing) {
                $finish->execute($user, $import, $open->execute($user, $import));
            } else {
                $move->execute($user, $import, $step);
            }
        }

        return redirect()->to(ImportAddress::of($import), 303);
    }
}
