<?php

declare(strict_types=1);

namespace App\Domain\Attributes\Queries;

use App\Models\CustomAttribute;
use App\Models\CustomAttributeLink;
use App\Models\CustomAttributeRelationship;
use App\Models\CustomAttributeValue;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Relaticle\CustomAttributes\Enums\LinkSide;

final readonly class AttributeHoldersQuery
{
    /**
     * How many records hold a value for the attribute, or are linked through it.
     */
    public function count(CustomAttribute $attribute): int
    {
        $definition = $attribute->relationshipDefinition();

        if (! $definition instanceof CustomAttributeRelationship) {
            return CustomAttributeValue::query()->withoutGlobalScopes()->holdingAValue($attribute)->count();
        }

        // An attribute that reads the same both ways holds the records of both ends.
        $records = $definition->is_symmetric
            ? $this->linked($definition, LinkSide::From)->union($this->linked($definition, LinkSide::To))
            : $this->linked($definition, $definition->nearEnd($attribute)->side);

        return DB::query()->fromSub($records, 'holders')->count();
    }

    private function linked(CustomAttributeRelationship $definition, LinkSide $side): Builder
    {
        return CustomAttributeLink::query()
            ->withoutGlobalScopes()
            ->select("{$side->idColumn()} as record")
            ->distinct()
            ->where('relationship_id', $definition->getKey())
            ->whereNull('active_until')
            ->toBase();
    }
}
