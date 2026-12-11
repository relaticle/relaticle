<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Management\Forms\Components;

use Filament\Forms\Components\Field;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Database\Eloquent\Model;
use Relaticle\CustomAttributes\Data\EntityConfigurationData;
use Relaticle\CustomAttributes\Enums\RelationshipCardinality;
use Relaticle\CustomAttributes\Facades\Entities;

/**
 * The polished presentation of the record configuration: the same child components the stock
 * fieldset holds, laid out as two entity cards with the cardinality between them.
 *
 * @internal
 */
final class RelationshipConfigurator extends Component
{
    public static function make(): static
    {
        $static = resolve(self::class);
        $static->configure();

        return $static;
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->view('custom-attributes::filament.forms.relationship-configurator');

        $this->columnSpanFull();
    }

    /**
     * The children by name, so the view places each one instead of counting on an order. A
     * component the shared closures hide is absent here too, so visibility is decided once, in PHP.
     *
     * @return array<string, Field>
     */
    public function getConfiguredFields(): array
    {
        $fields = [];

        foreach ($this->getChildSchema()?->getComponents() ?? [] as $component) {
            if ($component instanceof Field) {
                $fields[$component->getName()] = $component;
            }
        }

        return $fields;
    }

    public function getSourceEntity(): ?EntityConfigurationData
    {
        return $this->entity($this->stateAt('entity_type'));
    }

    public function getTargetEntity(): ?EntityConfigurationData
    {
        return $this->entity($this->stateAt('relationship.target_entity_type'));
    }

    /**
     * The cardinality in words, one clause per end with both record types named: the control
     * between the two cards has to read as the sentence it is choosing.
     */
    public function getCardinalitySentence(): ?string
    {
        $cardinality = RelationshipCardinality::tryFrom((string) $this->stateAt('relationship.cardinality'));
        $source = $this->getSourceEntity();
        $target = $this->getTargetEntity();

        if (! $cardinality instanceof RelationshipCardinality || ! $source instanceof EntityConfigurationData || ! $target instanceof EntityConfigurationData) {
            return null;
        }

        return $cardinality->sentence($source, $target, $this->isSymmetric());
    }

    public function getBanner(): string
    {
        $key = match (true) {
            $this->isSymmetric() => 'sync_banner_symmetric',
            $this->pairsAField() => 'sync_banner',
            $this->isEditing() => 'sync_banner_one_way_saved',
            default => 'sync_banner_one_way',
        };

        return __('custom-attributes::custom-attributes.field.form.record.'.$key, [
            'source' => $this->getSourceEntity()?->getSentenceLabel() ?? '',
            'sources' => $this->getSourceEntity()?->getSentenceLabel(plural: true) ?? '',
            'targets' => $this->getTargetEntity()?->getSentenceLabel(plural: true) ?? '',
        ]);
    }

    public function isEditing(): bool
    {
        $record = $this->getRecord();

        return $record instanceof Model && $record->exists;
    }

    /**
     * The name input belongs to every field type, so it stays in the shared grid above; the
     * source card mirrors it live rather than holding a second input over the same state.
     */
    public function getFieldNameStatePath(): string
    {
        return $this->resolveRelativeStatePath('name');
    }

    public function getFieldName(): string
    {
        $name = $this->stateAt('name');

        return is_string($name) && trim($name) !== ''
            ? $name
            : __('custom-attributes::custom-attributes.field.form.record.untitled_field');
    }

    public function isSymmetric(): bool
    {
        return $this->stateAt('relationship.is_symmetric') === true;
    }

    public function pairsAField(): bool
    {
        return ! $this->isSymmetric()
            && filled($this->stateAt('relationship.paired_field_name'));
    }

    private function entity(mixed $entityType): ?EntityConfigurationData
    {
        if (! is_string($entityType) || $entityType === '') {
            return null;
        }

        return Entities::getEntity($entityType);
    }

    private function stateAt(string $path): mixed
    {
        return $this->evaluate(fn (Get $get): mixed => $get($path));
    }
}
