<?php

declare(strict_types=1);

namespace App\Listeners\CustomAttributes;

use App\Enums\CrmEntity;
use App\Enums\CustomAttributeType;
use App\Models\CustomAttribute;
use App\Models\CustomAttributeRelationship;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Str;
use Relaticle\CustomAttributes\Events\RelationshipLinkClosed;
use Relaticle\CustomAttributes\Events\RelationshipLinkCreated;

final readonly class LogLinkChangeListener
{
    public function handle(RelationshipLinkCreated|RelationshipLinkClosed $event): void
    {
        $link = $event->link;

        if (! $event->definition instanceof CustomAttributeRelationship) {
            return;
        }

        $definition = $this->withSlots($event->definition);

        $fromRecord = $this->endRecord($event->record, $link->from_entity_type, $link->from_entity_id);
        $toRecord = $this->endRecord($event->record, $link->to_entity_type, $link->to_entity_id);

        if (! $fromRecord instanceof Model || ! $toRecord instanceof Model) {
            return;
        }

        $fromField = $definition->fromField instanceof CustomAttribute ? $definition->fromField : null;
        $toField = $definition->toField instanceof CustomAttribute ? $definition->toField : null;
        $opened = $event instanceof RelationshipLinkCreated;
        $causer = $event->context->actor;

        $this->log($fromRecord, $toRecord, $fromField, $toField, $link->to_entity_type, $definition, $opened, $causer);
        $this->log($toRecord, $fromRecord, $toField, $fromField, $link->from_entity_type, $definition, $opened, $causer);
    }

    private function log(
        Model $subject,
        Model $other,
        ?CustomAttribute $field,
        ?CustomAttribute $farField,
        string $farEntityType,
        CustomAttributeRelationship $definition,
        bool $opened,
        ?Model $causer,
    ): void {
        // A one-way field has no slot on the far end, so that entry borrows the near
        // field's code and type: what it renders is that field's link, seen from here.
        $slot = $field ?? $farField;
        $value = ['value' => (string) $other->getKey(), 'label' => $this->displayName($other)];
        $empty = ['value' => null, 'label' => '—'];

        activity((string) config('activitylog.default_log_name'))
            ->performedOn($subject)
            ->causedBy($causer)
            ->withProperties([
                'custom_attribute_changes' => [[
                    'code' => $slot instanceof CustomAttribute ? $slot->code : $definition->code,
                    'label' => $this->label($field, $farField, $farEntityType, $definition),
                    'type' => $slot instanceof CustomAttribute ? $slot->type : CustomAttributeType::RECORD->value,
                    'old' => $opened ? $empty : $value,
                    'new' => $opened ? $value : $empty,
                ]],
            ])
            ->event('custom_attribute_changes')
            ->log('custom_attribute_changes');
    }

    private function label(?CustomAttribute $field, ?CustomAttribute $farField, string $farEntityType, CustomAttributeRelationship $definition): string
    {
        if ($field instanceof CustomAttribute) {
            return $field->name;
        }

        if ($farField instanceof CustomAttribute) {
            return __(':field (:entity)', ['field' => $farField->name, 'entity' => Str::headline($farEntityType)]);
        }

        return $definition->code;
    }

    private function displayName(Model $record): string
    {
        $column = CrmEntity::tryFrom($record->getMorphClass())?->titleColumn() ?? 'name';

        $name = $record->getAttribute($column);

        return is_string($name) && $name !== '' ? $name : (string) $record->getKey();
    }

    // A definition change raises the event without loading the slots, and a listener outside
    // a panel request has no ambient tenant to scope them with.
    private function withSlots(CustomAttributeRelationship $definition): CustomAttributeRelationship
    {
        return $definition->loadMissing([
            'fromField' => function (BelongsTo $query): void {
                $query->withoutGlobalScopes();
            },
            'toField' => function (BelongsTo $query): void {
                $query->withoutGlobalScopes();
            },
        ]);
    }

    private function endRecord(?Model $writer, string $entityType, int|string $entityId): ?Model
    {
        if ($writer instanceof Model && $writer->getMorphClass() === $entityType && (string) $writer->getKey() === (string) $entityId) {
            return $writer;
        }

        $modelClass = Relation::getMorphedModel($entityType) ?? $entityType;

        if (! class_exists($modelClass) || ! is_subclass_of($modelClass, Model::class)) {
            return null;
        }

        return $modelClass::query()->find($entityId);
    }
}
