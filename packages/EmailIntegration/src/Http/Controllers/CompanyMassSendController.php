<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Http\Controllers;

use App\Features\EmailIntegration;
use App\Models\Company;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Companies\CompaniesTable;
use Filament\Facades\Filament;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Pennant\Feature;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Services\OpenMassSendComposer;

final readonly class CompanyMassSendController
{
    public function __construct(private OpenMassSendComposer $composer) {}

    public function store(Request $request, #[CurrentUser] User $user): JsonResponse
    {
        $workspace = Filament::getTenant();
        abort_unless($workspace instanceof Workspace && Feature::active(EmailIntegration::class) && ConnectedAccount::hasSendableFor($user, $workspace), 403);
        $request->validate(['ids' => ['required', 'array', 'max:'.CompaniesTable::MAX_SELECTED], 'ids.*' => ['string']]);

        return response()->json($this->composer->prepare(
            Company::withTrashed()->whereBelongsTo($workspace)->findMany($request->array('ids')),
            forCompanies: true,
        ));
    }
}
