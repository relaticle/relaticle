<?php

declare(strict_types=1);

namespace App\Web\Records\Controllers;

use App\Domain\Records\Queries\RecordTableQuery;
use App\Domain\Records\Support\RecordTable;
use App\Features\EmailIntegration;
use App\Models\User;
use App\Web\Records\Enums\RecordPage;
use App\Web\Records\Presenters\RecordPageDetails;
use App\Web\Records\Presenters\RecordPageProps;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Number;
use Laravel\Pennant\Feature;

final readonly class RecordPreviewController
{
    public function __construct(
        private RecordTable $table,
        private RecordTableQuery $query,
        private RecordPageProps $props,
        private RecordPageDetails $details,
    ) {}

    public function show(Request $request, #[RouteParameter('records')] RecordPage $records, #[RouteParameter('record')] string $record, #[CurrentUser] User $user): JsonResponse
    {
        $request->validate(['position' => ['required', 'integer', 'min:0']]);
        $workspace = $this->table->workspace();
        $found = $this->table->recordWithValues($records, $record);
        Gate::authorize('view', $found);
        $zone = $user->effectiveTimezone();

        return response()->json([
            'page' => [
                'record' => $this->props->record($records, $found, $workspace),
                'can' => $this->props->can($user, $workspace, $found),
                'details' => $this->details->all($records, $found, $workspace, $zone),
                'highlights' => $this->details->highlights($records, $found, $user, $zone),
                'nextTask' => $this->props->nextTask($found, $zone),
                'tabs' => $this->props->tabs($records, $user, $workspace, $found),
                'lateBadges' => (object) $this->props->lateBadges($records, $user, $found),
                'activity' => $this->props->latestActivity($found),
                'related' => $this->props->related($records, $user, $found, $zone),
                'hasEmail' => Feature::active(EmailIntegration::class),
            ],
            'place' => $this->place($records, $request, $user, $record),
            'strings' => $this->props->words($records),
        ]);
    }

    /**
     * @return array{position: int, previous: string|null, next: string|null, label: string}|null
     */
    private function place(RecordPage $records, Request $request, User $user, string $record): ?array
    {
        $workspace = $this->table->workspace();
        $opened = $this->table->open($records, $user, $workspace, $request->query->all(), isBareArrival: false);
        $rows = $this->table->rows($records, $user, $workspace, $opened, max(1, $request->integer('page', 1)));
        $place = $this->query->place($records, $user, $workspace, $rows, $record, $request->integer('position'));

        return $place === null ? null : [
            'position' => $place['position'],
            'previous' => $place['previous'],
            'next' => $place['next'],
            'label' => __('filament/record-page.preview.position', [
                'position' => Number::format($place['position'] + 1),
                'total' => Number::format($place['total']),
                'label' => __("{$records->words()}.navigation_label"),
            ]),
        ];
    }
}
