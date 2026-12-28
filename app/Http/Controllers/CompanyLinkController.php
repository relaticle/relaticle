<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\CrmEntity;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Services\Companies\CompaniesTable;
use App\Services\Companies\CompanyCells;
use App\Support\CustomAttributes\WorkspaceCustomAttributes;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

final readonly class CompanyLinkController
{
    public function index(#[RouteParameter('company')] string $company, #[RouteParameter('attribute')] string $attribute, CompaniesTable $table, CompanyCells $cells, WorkspaceCustomAttributes $attributes): JsonResponse
    {
        $record = Company::withTrashed()->whereBelongsTo($table->workspace())->findOrFail($company);
        Gate::authorize('view', $record);

        $linked = $attributes->forEntity($table->workspace(), CrmEntity::Company->value)->firstWhere('id', $attribute);

        return response()->json($linked instanceof CustomAttribute ? $cells->linkedRecords($record, $linked) : []);
    }
}
