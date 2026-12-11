<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Concerns\Forms;

use Relaticle\CustomAttributes\Filament\Integration\Components\Forms\RecordSelectInput\RecordSelectInputComponent;
use Relaticle\CustomAttributes\Filament\Integration\Components\Forms\RelationshipPicker\RelationshipPickerComponent;
use Relaticle\CustomAttributes\Models\CustomAttribute;
use Relaticle\CustomAttributes\Models\CustomAttributeRelationship;
use Relaticle\CustomAttributes\Services\Relationships\MissingRelationshipDefinitions;

/**
 * What both link types configure the same way: where the input looks, how many records it
 * takes, and what it does when the field points nowhere.
 *
 * @internal
 */
trait ConfiguresRecordSelects
{
    private const int MAX_MULTIPLE_RECORDS = 100;

    /**
     * @template TComponent of RecordSelectInputComponent|RelationshipPickerComponent
     *
     * @param  TComponent  $component
     * @return TComponent
     */
    protected function configureRecordSelect(RecordSelectInputComponent|RelationshipPickerComponent $component, CustomAttribute $customAttribute): RecordSelectInputComponent|RelationshipPickerComponent
    {
        $definition = $customAttribute->relationshipDefinition();
        $allowMultiple = $customAttribute->allowsMultipleRecords();
        $maxValues = $allowMultiple ? self::MAX_MULTIPLE_RECORDS : 1;

        $component
            ->customAttribute($customAttribute)
            ->lookupType($customAttribute->targetEntityType())
            ->allowMultiple($allowMultiple)
            ->maxValues($maxValues)
            ->placeholder(__('custom-attributes::custom-attributes.record.search_placeholder'))
            ->emptyStateLabel(__('custom-attributes::custom-attributes.record.empty_state_label'))
            ->addLabel(__('custom-attributes::custom-attributes.record.add_record_placeholder'))
            ->rules($this->recordValueRules($definition, $maxValues));

        // A hidden field is never dehydrated, so a form that cannot show the field cannot
        // write it either, which is what a missing definition should mean on a write path.
        if (! $definition instanceof CustomAttributeRelationship) {
            resolve(MissingRelationshipDefinitions::class)->report($customAttribute);

            $component->hidden();
        }

        return $component;
    }

    /**
     * Cardinality caps a relationship slot, and says so in words the user can act on, so a
     * count rule beside it would report one mistake twice. A field with no definition still
     * needs one.
     *
     * @return array<int, string>
     */
    private function recordValueRules(?CustomAttributeRelationship $definition, int $maxValues): array
    {
        return $definition instanceof CustomAttributeRelationship
            ? ['array']
            : ['array', 'max:'.$maxValues];
    }
}
