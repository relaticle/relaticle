<?php

declare(strict_types=1);

namespace App\Web\Records\Controllers;

use App\Attributes\ActiveWorkspace;
use App\Enums\CrmEntity;
use App\Models\CustomAttribute;
use App\Models\Workspace;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Relaticle\CustomAttributes\Services\Relationships\CardinalityGuard;

final readonly class RecordLinkConflictController
{
    public function show(Request $request, #[RouteParameter('attribute')] string $attribute, #[ActiveWorkspace] Workspace $workspace, CardinalityGuard $guard): JsonResponse
    {
        $link = CustomAttribute::query()->where('tenant_id', $workspace->getKey())->withRelationshipDefinition()->findOrFail($attribute);
        $target = $link->targetEntityType();
        abort_if($target === null, 404);
        Gate::authorize('viewAny', CrmEntity::from($target)->model());

        return response()->json([
            'conflict' => $guard->holderConflict($link, $request->filled('record') ? $request->string('record')->toString() : null, $request->string('target')->toString()),
        ]);
    }
}
