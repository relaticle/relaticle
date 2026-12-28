<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\Companies\CompaniesTable;
use App\Services\Records\RecordActivity;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final readonly class CompanyActivityController
{
    private const int LISTED = 20;

    public function index(Request $request, #[RouteParameter('company')] string $company, CompaniesTable $table, RecordActivity $activity): JsonResponse
    {
        $record = $table->company($company);
        Gate::authorize('view', $record);

        return response()->json($activity->byWeek($record, max(self::LISTED, $request->integer('count'))));
    }
}
