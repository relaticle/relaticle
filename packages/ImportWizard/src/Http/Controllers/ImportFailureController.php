<?php

declare(strict_types=1);

namespace Relaticle\ImportWizard\Http\Controllers;

use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Relaticle\ImportWizard\Actions\MarkImportFailed;
use Relaticle\ImportWizard\Attributes\OpenedImport;
use Relaticle\ImportWizard\Models\Import;

final readonly class ImportFailureController
{
    /** Ends an import whose job died, so the member can start a new one. */
    public function store(#[CurrentUser] User $user, #[OpenedImport] Import $import, MarkImportFailed $mark): RedirectResponse
    {
        $mark->execute($user, $import);

        return back(303);
    }
}
