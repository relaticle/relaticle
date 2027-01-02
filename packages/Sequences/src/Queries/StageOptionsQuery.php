<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Queries;

use App\Enums\CustomAttributes\OpportunityField;
use App\Models\CustomAttribute;
use App\Models\Workspace;
use Relaticle\CustomAttributes\Models\Scopes\TenantScope;

final readonly class StageOptionsQuery
{
    /** @return array<string, string> */
    public function names(Workspace $workspace): array
    {
        $field = CustomAttribute::query()->withoutGlobalScope(TenantScope::class)->where('tenant_id', $workspace->id)
            ->where('entity_type', 'opportunity')->where('code', OpportunityField::STAGE->value)->active()->with('options')->first();

        return $field?->options->sortBy('sort_order')->pluck('name', 'id')->all() ?? [];
    }
}
