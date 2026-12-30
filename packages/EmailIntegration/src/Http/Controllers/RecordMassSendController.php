<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Http\Controllers;

use App\Domain\Records\Support\RecordTable;
use App\Features\EmailIntegration;
use App\Models\User;
use App\Web\Records\Enums\RecordPage;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Pennant\Feature;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Services\OpenMassSendComposer;

final readonly class RecordMassSendController
{
    public function __construct(private OpenMassSendComposer $composer, private RecordTable $table) {}

    public function store(#[RouteParameter('records')] RecordPage $records, Request $request, #[CurrentUser] User $user): JsonResponse
    {
        $workspace = $this->table->workspace();
        abort_unless(Feature::active(EmailIntegration::class) && ConnectedAccount::hasSendableFor($user, $workspace), 403);
        $request->validate(['ids' => ['required', 'array', 'max:'.RecordTable::MAX_SELECTED], 'ids.*' => ['string']]);

        return response()->json($this->composer->prepare(
            $this->table->records($records, $request->array('ids')),
            forCompanies: true,
        ));
    }
}
