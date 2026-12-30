<?php

declare(strict_types=1);

namespace App\Web\Records\Controllers;

use App\Attributes\ActiveWorkspace;
use App\Domain\Records\Support\RecordTable;
use App\Models\User;
use App\Models\Workspace;
use App\Services\FilterBar\FilterField;
use App\Web\Records\Enums\RecordPage;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final readonly class RecordFilterOptionController
{
    public function index(#[RouteParameter('records')] RecordPage $records, Request $request, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, RecordTable $table): JsonResponse
    {
        abort_unless($user->can('viewAny', $records->entity()->model()), 403);

        $field = $table->catalog($records->entity(), $user, $workspace, [])[$request->string('field')->toString()] ?? null;

        return response()->json($field instanceof FilterField ? $field->searchedOptions($user, $request->string('search')->toString()) : []);
    }
}
