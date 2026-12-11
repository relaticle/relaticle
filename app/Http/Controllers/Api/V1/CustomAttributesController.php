<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\Api\V1\IndexCustomAttributesRequest;
use App\Http\Resources\V1\CustomAttributeResource;
use App\Models\CustomAttribute;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Knuckles\Scribe\Attributes\Endpoint;
use Knuckles\Scribe\Attributes\ResponseFromApiResource;

/**
 * @group Custom Attributes
 *
 * List custom attribute definitions configured for your workspace.
 */
final readonly class CustomAttributesController
{
    #[Endpoint('List custom attributes')]
    #[ResponseFromApiResource(CustomAttributeResource::class, CustomAttribute::class, collection: true, paginate: 15)]
    public function index(IndexCustomAttributesRequest $request): AnonymousResourceCollection
    {
        /** @var User $user */
        $user = $request->user();

        $workspaceId = $user->currentWorkspace->getKey();

        $query = CustomAttribute::query()
            ->withoutGlobalScopes()
            ->where('tenant_id', $workspaceId)
            ->active()
            ->with(['options' => fn (Relation $q): Relation => $q->withoutGlobalScopes()]);

        $query->when($request->validated('entity_type'), fn (mixed $q, string $type) => $q->where('entity_type', $type));

        return CustomAttributeResource::collection($query->paginate($request->safe()->integer('per_page', 15)));
    }
}
