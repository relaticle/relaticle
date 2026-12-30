<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\Records\RecordActivity;
use App\Services\Records\RecordTable;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final readonly class RecordActivityController
{
    private const int LISTED = 20;

    public function index(Request $request, #[RouteParameter('company')] string $company, RecordTable $table, RecordActivity $activity): JsonResponse
    {
        $record = $table->company($company);
        Gate::authorize('view', $record);

        return response()->json($activity->byWeek($record, max(self::LISTED, $request->integer('count'))));
    }
}
