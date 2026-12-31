<?php

declare(strict_types=1);

namespace App\Web\Records\Controllers;

use App\Attributes\ActiveWorkspace;
use App\Domain\Records\Queries\RecordsQuery;
use App\Models\Company;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\User;
use App\Models\Workspace;
use App\Web\Records\Enums\RecordPage;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Http\JsonResponse;
use Relaticle\Enrichment\AutofillRuns;

final readonly class RecordAutofillController
{
    public function __construct(
        private RecordsQuery $query,
        private AutofillRuns $runs,
    ) {}

    public function show(#[RouteParameter('records')] RecordPage $records, #[RouteParameter('record')] string $record, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace): JsonResponse
    {
        $found = $this->record($workspace, $records, $record, $user);

        return response()->json([
            ...$this->runs->recordCost($workspace, $found),
            'items' => $this->runs->items($workspace, $found),
        ]);
    }

    public function store(#[RouteParameter('records')] RecordPage $records, #[RouteParameter('record')] string $record, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace): JsonResponse
    {
        $found = $this->record($workspace, $records, $record, $user);
        $attributes = $this->runs->attributes($workspace, $found->getMorphClass());

        return response()->json($this->runs->start($user, array_values($attributes->all()), [(string) $found->getKey()])['notices']);
    }

    private function record(Workspace $workspace, RecordPage $records, string $id, User $user): Company|People
    {
        $record = $this->query->find($workspace, $records->entity(), $id);
        abort_if($record instanceof Opportunity || $record->trashed(), 404);
        abort_unless($user->can('update', $record), 403);

        return $record;
    }
}
