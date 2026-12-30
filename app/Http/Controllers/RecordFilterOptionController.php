<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\RecordPage;
use App\Models\User;
use App\Services\FilterBar\FilterField;
use App\Services\Records\RecordTable;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final readonly class RecordFilterOptionController
{
    public function index(#[RouteParameter('records')] RecordPage $records, Request $request, RecordTable $table, #[CurrentUser] User $user): JsonResponse
    {
        abort_unless($user->can('viewAny', $records->entity()->model()), 403);

        $field = $table->catalog($records, $user, $table->workspace(), [])[$request->string('field')->toString()] ?? null;

        return response()->json($field instanceof FilterField ? $field->searchedOptions($user, $request->string('search')->toString()) : []);
    }
}
