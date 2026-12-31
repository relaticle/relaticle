<?php

declare(strict_types=1);

namespace Relaticle\ImportWizard\Http\Controllers;

use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Relaticle\ImportWizard\Actions\StartImport;
use Relaticle\ImportWizard\Attributes\OpenedImport;
use Relaticle\ImportWizard\Http\ViewModels\ImportRunViewModel;
use Relaticle\ImportWizard\Models\Import;

final readonly class ImportRunController
{
    public function show(#[OpenedImport] Import $import): JsonResponse
    {
        return $this->answer($import);
    }

    public function store(#[CurrentUser] User $user, #[OpenedImport] Import $import, StartImport $start): JsonResponse
    {
        $start->execute($user, $import);

        return $this->answer($import->refresh());
    }

    private function answer(Import $import): JsonResponse
    {
        return response()->json(['run' => $import->status->isStarted() ? new ImportRunViewModel($import)->toArray() : null]);
    }
}
