<?php

declare(strict_types=1);

namespace Relaticle\ImportWizard\Http\Controllers;

use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Relaticle\ImportWizard\Actions\SaveColumnMappings;
use Relaticle\ImportWizard\Attributes\OpenedImport;
use Relaticle\ImportWizard\Http\Requests\ImportMappingRequest;
use Relaticle\ImportWizard\Http\Support\ImportAddress;
use Relaticle\ImportWizard\Models\Import;

final readonly class ImportMappingController
{
    public function update(ImportMappingRequest $request, #[CurrentUser] User $user, #[OpenedImport] Import $import, SaveColumnMappings $save): RedirectResponse
    {
        $save->execute($user, $import, $request->columns());

        return redirect()->to(ImportAddress::of($import), 303);
    }
}
