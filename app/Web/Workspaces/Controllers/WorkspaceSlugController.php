<?php

declare(strict_types=1);

namespace App\Web\Workspaces\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

final readonly class WorkspaceSlugController
{
    public function show(Request $request): JsonResponse
    {
        return response()->json(['slug' => Str::slug($request->string('name')->limit(255, '')->toString())]);
    }
}
