<?php

declare(strict_types=1);

namespace App\Web\Attributes\Controllers;

use App\Attributes\ActiveWorkspace;
use App\Domain\Attributes\Queries\AttributeHoldersQuery;
use App\Domain\Attributes\Queries\AttributesQuery;
use App\Models\Workspace;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Number;

final readonly class AttributeHolderController
{
    /**
     * What a member reads before an attribute goes, and its values with it.
     */
    public function index(#[RouteParameter('attribute')] string $id, #[ActiveWorkspace] Workspace $workspace, AttributesQuery $attributes, AttributeHoldersQuery $holders): JsonResponse
    {
        Gate::authorize('manageAttributes', $workspace);

        $count = $holders->count($attributes->find($workspace, $id));

        return response()->json([
            'warning' => trans_choice('custom-attributes::custom-attributes.field.actions.delete_modal_description', $count, ['count' => Number::format($count)]),
        ]);
    }
}
