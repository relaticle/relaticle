<?php

declare(strict_types=1);

use App\Actions\CustomAttributes\CreateCustomAttribute;
use App\Models\CustomAttribute;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Relaticle\Chat\Tools\BaseReadListTool;

function pushPastRelaColumnCap(User $user, string $entityType, string $code): void
{
    $fields = fn (): Builder => CustomAttribute::query()
        ->where('tenant_id', $user->currentWorkspace->getKey())
        ->where('entity_type', $entityType)
        ->active();

    $customAttributeColumnCap = new ReflectionClassConstant(BaseReadListTool::class, 'BLOCK_COLUMN_LIMIT')->getValue() - 1;

    for ($filler = 1; $fields()->where('code', '!=', $code)->count() < $customAttributeColumnCap; $filler++) {
        app(CreateCustomAttribute::class)->execute($user, [
            'entity_type' => $entityType,
            'name' => "Column filler {$filler}",
            'type' => 'text',
        ]);
    }

    $fields()->whereNull('sort_order')->update(['sort_order' => 0]);
    $fields()->where('code', $code)->update(['sort_order' => $fields()->max('sort_order') + 1]);
}
