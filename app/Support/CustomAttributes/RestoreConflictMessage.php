<?php

declare(strict_types=1);

namespace App\Support\CustomAttributes;

use App\Models\CustomAttribute;
use App\Queries\CustomAttributes\EntitiesByFieldValueQuery;
use Closure;
use Illuminate\Database\Eloquent\Model;

final readonly class RestoreConflictMessage
{
    public function __construct(private EntitiesByFieldValueQuery $entitiesByFieldValue) {}

    /** @param  Closure(Model): ?string  $recordTitle */
    public function for(Model $record, Closure $recordTitle): ?string
    {
        if (! method_exists($record, 'takenUniqueCustomAttributeValues')) {
            return null;
        }

        /** @var array{customAttribute: CustomAttribute, value: string}|null $taken */
        $taken = $record->takenUniqueCustomAttributeValues()->first();

        if ($taken === null) {
            return null;
        }

        $holder = $this->entitiesByFieldValue->get($record::class, $taken['customAttribute'], [$taken['value']], 1)->first();
        $holderTitle = $holder instanceof Model ? $recordTitle($holder) : null;

        return $holderTitle === null
            ? __('filament/panel.restore_blocked.conflict_with_unknown_holder', ['value' => $taken['value'], 'field' => $taken['customAttribute']->name])
            : __('filament/panel.restore_blocked.conflict', ['value' => $taken['value'], 'field' => $taken['customAttribute']->name, 'holder' => $holderTitle]);
    }
}
