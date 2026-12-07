<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Components\Infolists;

use Filament\Infolists\Components\ViewEntry;
use Illuminate\Database\Eloquent\Model;
use Relaticle\CustomAttributes\Facades\Entities;
use Relaticle\CustomAttributes\Filament\Integration\Base\AbstractInfolistEntry;
use Relaticle\CustomAttributes\Filament\Integration\Support\RecordChips;
use Relaticle\CustomAttributes\Models\Contracts\HasCustomAttributes;
use Relaticle\CustomAttributes\Models\CustomAttribute;
use Relaticle\CustomAttributes\Models\CustomAttributeRelationship;
use Relaticle\CustomAttributes\Services\Relationships\MissingRelationshipDefinitions;

final class RecordEntry extends AbstractInfolistEntry
{
    public function make(CustomAttribute $customAttribute, ?Model $record = null): ViewEntry
    {
        $definition = $customAttribute->relationshipDefinition();

        // The entry has nothing to read without a definition, so it leaves the infolist alone.
        if (! $definition instanceof CustomAttributeRelationship) {
            resolve(MissingRelationshipDefinitions::class)->report($customAttribute);

            return ViewEntry::make($customAttribute->getFieldName())
                ->label($customAttribute->name)
                ->view('custom-attributes::infolists.record-entry')
                ->state(['records' => [], 'multiple' => false, 'chipsView' => null])
                ->hidden();
        }

        $entity = Entities::getEntity($definition->farEnd($customAttribute)->entityType);
        $isMultiSelect = $customAttribute->allowsMultipleRecords();

        return ViewEntry::make($customAttribute->getFieldName())
            ->label($customAttribute->name)
            ->view('custom-attributes::infolists.record-entry')
            ->state(function (HasCustomAttributes $record) use ($customAttribute, $entity, $isMultiSelect): array {
                $value = $record->getCustomAttributeValue($customAttribute);
                $recordIds = match (true) {
                    $value === null => [],
                    is_array($value) => $value,
                    default => [$value],
                };

                $chips = resolve(RecordChips::class);

                return [
                    'records' => $chips->build($entity, $recordIds, $this->provenance($chips, $record, $customAttribute)),
                    'multiple' => $isMultiSelect,
                    'chipsView' => $customAttribute->supportsPairing() ? 'custom-attributes::records.chips' : null,
                ];
            });
    }

    /**
     * One record's page can afford the actor morph, which a table page cannot, so this is the
     * one surface that says who made the link rather than only when it was made.
     *
     * @return array<string, string>
     */
    private function provenance(RecordChips $chips, HasCustomAttributes $record, CustomAttribute $customAttribute): array
    {
        if (! $customAttribute->supportsPairing() || ! $record instanceof Model) {
            return [];
        }

        $record->loadMissing(['outgoingLinks.createdBy', 'incomingLinks.createdBy']);

        return $chips->provenance($record, $customAttribute);
    }
}
