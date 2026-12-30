<?php

declare(strict_types=1);

namespace App\Web\Records\Controllers;

use App\Domain\Records\Support\RecordTable;
use App\Models\Company;
use App\Models\User;
use App\Web\Records\Enums\RecordPage;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Http\JsonResponse;
use Relaticle\Enrichment\AutofillRuns;

final readonly class RecordAutofillController
{
    public function __construct(
        private RecordTable $table,
        private AutofillRuns $runs,
    ) {}

    public function show(#[RouteParameter('records')] RecordPage $records, #[RouteParameter('record')] string $record, #[CurrentUser] User $user): JsonResponse
    {
        $workspace = $this->table->workspace();
        $found = $this->record($records, $record, $user);

        return response()->json([
            ...$this->runs->recordCost($workspace, $found),
            'items' => $this->runs->items($workspace, $found),
        ]);
    }

    public function store(#[RouteParameter('records')] RecordPage $records, #[RouteParameter('record')] string $record, #[CurrentUser] User $user): JsonResponse
    {
        $found = $this->record($records, $record, $user);
        $attributes = $this->runs->attributes($this->table->workspace(), $found->getMorphClass());

        return response()->json($this->runs->start($user, array_values($attributes->all()), [(string) $found->getKey()])['notices']);
    }

    private function record(RecordPage $records, string $id, User $user): Company
    {
        $record = $this->table->record($records, $id);
        abort_if($record->trashed(), 404);
        abort_unless($user->can('update', $record), 403);

        return $record;
    }
}
