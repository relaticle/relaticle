<?php

declare(strict_types=1);

namespace App\Web\Records\Controllers;

use App\Enums\CrmEntity;
use App\Web\Records\Presenters\RecordOptions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

final readonly class RecordOptionController
{
    public function index(Request $request, RecordOptions $options): JsonResponse
    {
        $request->validate([
            'types' => ['required', 'array'],
            'types.*' => ['required', Rule::enum(CrmEntity::class)],
            'search' => ['nullable', 'string', 'max:255'],
            'unlinked' => ['nullable', 'string'],
        ]);

        $types = array_map(CrmEntity::from(...), array_values(array_unique($request->array('types'))));

        foreach ($types as $type) {
            Gate::authorize('viewAny', $type->model());
        }

        return response()->json($options->search($types, $request->string('search')->trim()->toString(), $request->input('unlinked')));
    }
}
