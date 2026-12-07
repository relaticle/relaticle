<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Components\Infolists;

use Filament\Infolists\Components\ViewEntry;
use Illuminate\Database\Eloquent\Model;
use Relaticle\CustomAttributes\Facades\Entities;
use Relaticle\CustomAttributes\Filament\Integration\Base\AbstractInfolistEntry;
use Relaticle\CustomAttributes\Filament\Integration\Support\RecordChips;
use Relaticle\CustomAttributes\Models\Contracts\HasCustomFields;
use Relaticle\CustomAttributes\Models\CustomField;
use Relaticle\CustomAttributes\Models\CustomFieldRelationship;
use Relaticle\CustomAttributes\Services\Relationships\MissingRelationshipDefinitions;

final class RecordEntry extends AbstractInfolistEntry
{
    public function make(CustomField $customField, ?Model $record = null): ViewEntry
    {
        $definition = $customField->relationshipDefinition();

        // The entry has nothing to read without a definition, so it leaves the infolist alone.
        if (! $definition instanceof CustomFieldRelationship) {
            resolve(MissingRelationshipDefinitions::class)->report($customField);

            return ViewEntry::make($customField->getFieldName())
                ->label($customField->name)
                ->view('custom-fields::infolists.record-entry')
                ->state(['records' => [], 'multiple' => false, 'chipsView' => null])
                ->hidden();
        }

        $entity = Entities::getEntity($definition->farEnd($customField)->entityType);
        $isMultiSelect = $customField->allowsMultipleRecords();

        return ViewEntry::make($customField->getFieldName())
            ->label($customField->name)
            ->view('custom-fields::infolists.record-entry')
            ->state(function (HasCustomFields $record) use ($customField, $entity, $isMultiSelect): array {
                $value = $record->getCustomFieldValue($customField);
                $recordIds = match (true) {
                    $value === null => [],
                    is_array($value) => $value,
                    default => [$value],
                };

                $chips = resolve(RecordChips::class);

                return [
                    'records' => $chips->build($entity, $recordIds, $this->provenance($chips, $record, $customField)),
                    'multiple' => $isMultiSelect,
                    'chipsView' => $customField->supportsPairing() ? 'custom-fields::records.chips' : null,
                ];
            });
    }

    /**
     * One record's page can afford the actor morph, which a table page cannot, so this is the
     * one surface that says who made the link rather than only when it was made.
     *
     * @return array<string, string>
     */
    private function provenance(RecordChips $chips, HasCustomFields $record, CustomField $customField): array
    {
        if (! $customField->supportsPairing() || ! $record instanceof Model) {
            return [];
        }

        $record->loadMissing(['outgoingLinks.createdBy', 'incomingLinks.createdBy']);

        return $chips->provenance($record, $customField);
    }
}
