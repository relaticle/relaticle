<?php

declare(strict_types=1);

namespace App\Actions\Onboarding;

use App\Enums\CustomAttributes\OpportunityField;
use App\Models\CustomAttribute;
use App\Models\CustomAttributeOption;
use App\Models\Opportunity;
use App\Models\Workspace;
use App\Onboarding\FieldOptionRows;
use Illuminate\Support\Facades\DB;
use Relaticle\CustomAttributes\Enums\OptionCategory;
use Relaticle\CustomAttributes\Facades\Entities;

final readonly class ApplyStagePreset
{
    /**
     * @param  array<string, string>  $preset
     * @param  array<string, OptionCategory>  $categories
     */
    public function execute(Workspace $workspace, array $preset, array $categories): void
    {
        $entityType = Entities::getEntity(Opportunity::class)?->getAlias() ?? Opportunity::class;

        $stage = CustomAttribute::query()
            ->withoutGlobalScopes()
            ->where('tenant_id', $workspace->getKey())
            ->where('entity_type', $entityType)
            ->where('code', OpportunityField::STAGE->value)
            ->first();

        if (! $stage instanceof CustomAttribute) {
            return;
        }

        if (Opportunity::query()->withoutGlobalScopes()->where('workspace_id', $workspace->getKey())->exists()) {
            return;
        }

        // insert() and a builder delete fire no model events: a preset is a default, not an edit.
        DB::transaction(function () use ($workspace, $stage, $preset, $categories): void {
            CustomAttributeOption::query()->withoutGlobalScopes()->where('custom_attribute_id', $stage->getKey())->delete();

            CustomAttributeOption::query()->insert(FieldOptionRows::build(
                (string) $workspace->getKey(),
                (string) $stage->getKey(),
                (string) $stage->getRawOriginal('type'),
                array_keys($preset),
                $preset,
                $categories,
                now(),
            ));
        });

        // Builder writes fire no option events. The touch fires the field events that clear the schema and visibility caches.
        $stage->touch();
    }
}
