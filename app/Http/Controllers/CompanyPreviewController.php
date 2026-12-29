<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Features\EmailIntegration;
use App\Models\User;
use App\Queries\Companies\CompanyTableQuery;
use App\Services\Companies\CompaniesTable;
use App\Services\Companies\CompanyDetails;
use App\Services\Companies\CompanyRecordProps;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Number;
use Laravel\Pennant\Feature;

final readonly class CompanyPreviewController
{
    public function __construct(
        private CompaniesTable $table,
        private CompanyTableQuery $companies,
        private CompanyRecordProps $record,
        private CompanyDetails $details,
    ) {}

    public function show(Request $request, #[RouteParameter('company')] string $company, #[CurrentUser] User $user): JsonResponse
    {
        $request->validate(['position' => ['required', 'integer', 'min:0']]);
        $workspace = $this->table->workspace();
        $found = $this->table->companyWithValues($company);
        Gate::authorize('view', $found);
        $zone = $user->effectiveTimezone();

        return response()->json([
            'page' => [
                'company' => $this->record->company($found, $workspace),
                'can' => $this->record->can($user, $workspace, $found),
                'details' => $this->details->all($found, $workspace, $zone),
                'highlights' => $this->details->highlights($found, $user, $zone),
                'nextTask' => $this->record->nextTask($found, $zone),
                'tabs' => $this->record->tabs($user, $workspace, $found),
                'lateBadges' => (object) $this->record->lateBadges($user, $found),
                'activity' => $this->record->latestActivity($found),
                'related' => $this->record->related($user, $found, $zone),
                'hasEmail' => Feature::active(EmailIntegration::class),
            ],
            'place' => $this->place($request, $user, $company),
            'strings' => $this->record->words(),
        ]);
    }

    /**
     * @return array{position: int, previous: string|null, next: string|null, label: string}|null
     */
    private function place(Request $request, User $user, string $company): ?array
    {
        $workspace = $this->table->workspace();
        $opened = $this->table->open($user, $workspace, $request->query->all(), isBareArrival: false);
        $rows = $this->table->rows($user, $workspace, $opened, max(1, $request->integer('page', 1)));
        $place = $this->companies->place($user, $workspace, $rows, $company, $request->integer('position'));

        return $place === null ? null : [
            'position' => $place['position'],
            'previous' => $place['previous'],
            'next' => $place['next'],
            'label' => __('filament/record-page.preview.position', [
                'position' => Number::format($place['position'] + 1),
                'total' => Number::format($place['total']),
                'label' => __('filament/resources/company.navigation_label'),
            ]),
        ];
    }
}
