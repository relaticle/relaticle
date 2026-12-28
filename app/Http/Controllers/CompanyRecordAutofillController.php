<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\User;
use App\Services\Companies\CompaniesTable;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Http\JsonResponse;
use Relaticle\Enrichment\AutofillRuns;

final readonly class CompanyRecordAutofillController
{
    public function __construct(
        private CompaniesTable $table,
        private AutofillRuns $runs,
    ) {}

    public function show(#[RouteParameter('company')] string $company, #[CurrentUser] User $user): JsonResponse
    {
        $workspace = $this->table->workspace();
        $record = $this->company($company, $user);

        return response()->json([
            ...$this->runs->recordCost($workspace, $record),
            'items' => $this->runs->items($workspace, $record),
        ]);
    }

    public function store(#[RouteParameter('company')] string $company, #[CurrentUser] User $user): JsonResponse
    {
        $record = $this->company($company, $user);
        $attributes = $this->runs->attributes($this->table->workspace(), $record->getMorphClass());

        return response()->json($this->runs->start($user, array_values($attributes->all()), [(string) $record->getKey()])['notices']);
    }

    private function company(string $id, User $user): Company
    {
        $company = Company::query()->whereBelongsTo($this->table->workspace())->findOrFail($id);
        abort_unless($user->can('update', $company), 403);

        return $company;
    }
}
