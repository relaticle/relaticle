<?php

declare(strict_types=1);

use App\Actions\CustomFields\CreateCustomField;
use App\Models\CustomField;
use App\Models\User;

function pushPastRelaColumnCap(User $user, string $entityType, string $code): void
{
    $fields = fn () => CustomField::query()
        ->where('tenant_id', $user->currentWorkspace->getKey())
        ->where('entity_type', $entityType)
        ->active();

    for ($filler = 1; $fields()->where('code', '!=', $code)->count() < 5; $filler++) {
        app(CreateCustomField::class)->execute($user, [
            'entity_type' => $entityType,
            'name' => "Column filler {$filler}",
            'type' => 'text',
        ]);
    }

    $fields()->whereNull('sort_order')->update(['sort_order' => 0]);
    $fields()->where('code', $code)->update(['sort_order' => $fields()->max('sort_order') + 1]);
}
