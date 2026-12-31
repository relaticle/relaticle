<?php

declare(strict_types=1);

namespace App\Domain\Attributes\Actions;

use App\Enums\CrmEntity;
use App\Enums\WorkspaceCapability;
use App\Models\CustomAttribute;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\DB;

final readonly class ReorderAttributes
{
    /**
     * Shares the places the given attributes hold among them, in the given order. The rest keep theirs,
     * so a list that shows only some attributes moves only those.
     *
     * @param  list<string>  $ids
     */
    public function execute(User $user, Workspace $workspace, CrmEntity $entity, array $ids): void
    {
        abort_unless($user->hasWorkspaceCapability($workspace->getKey(), WorkspaceCapability::FieldsManage), 403);

        DB::transaction(function () use ($workspace, $entity, $ids): void {
            $attributes = CustomAttribute::query()
                ->withoutGlobalScopes()
                ->where('tenant_id', $workspace->getKey())
                ->where('entity_type', $entity->value)
                ->orderBy('sort_order')
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $moved = collect($ids)->unique()->map(static fn (string $id): ?CustomAttribute => $attributes->get($id))->filter()->values();
            $places = $moved->keyBy('id');

            foreach ($attributes->values() as $place => $attribute) {
                $placed = $places->has($attribute->id) ? $moved->shift() : $attribute;

                if ($placed->sort_order !== $place) {
                    $placed->update(['sort_order' => $place]);
                }
            }
        });
    }
}
