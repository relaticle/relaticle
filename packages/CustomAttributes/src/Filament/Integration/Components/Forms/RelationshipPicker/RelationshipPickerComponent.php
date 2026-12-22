<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Components\Forms\RelationshipPicker;

use Closure;
use Filament\Forms\Components\Contracts\HasNestedRecursiveValidationRules as HasNestedRecursiveValidationRulesContract;
use Filament\Forms\Components\Field;
use Filament\Support\Components\Attributes\ExposedLivewireMethod;
use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\Renderless;
use Relaticle\CustomAttributes\Data\EntityConfigurationData;
use Relaticle\CustomAttributes\Filament\Integration\Concerns\Forms\SelectsRecords;
use Relaticle\CustomAttributes\Filament\Integration\Support\RecordChips;
use Relaticle\CustomAttributes\Models\CustomAttribute;
use Relaticle\CustomAttributes\Models\CustomAttributeRelationship;
use Relaticle\CustomAttributes\Services\Relationships\CardinalityGuard;

/**
 * The paired relationship's input: the record select plus everything pairing adds. Chips the
 * user can unlink, an inline confirmation before a record is taken from its holder, a page to
 * create the record it could not find, and where each existing link came from.
 */
final class RelationshipPickerComponent extends Field implements HasNestedRecursiveValidationRulesContract
{
    use SelectsRecords;

    protected string $view = 'custom-attributes::forms.relationship-picker';

    protected bool|Closure $isInline = false;

    public function inline(bool|Closure $condition = true): static
    {
        $this->isInline = $condition;

        return $this;
    }

    public function isInline(): bool
    {
        return (bool) $this->evaluate($this->isInline);
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpRecordSelect();
    }

    /**
     * Where each selected link came from, for the chip's hover. Candidates in the dropdown are
     * not linked yet, so only the selected records carry it.
     *
     * @return array<string, string>
     */
    private function provenance(): array
    {
        $customAttribute = $this->getCustomAttributeDefinition();

        // A component built outside a schema, as the import path does, has no record to read
        // provenance from and asking for one would fail before it could say so.
        if (! $customAttribute instanceof CustomAttribute || ! isset($this->container)) {
            return [];
        }

        $record = $this->getRecord();

        if (! $record instanceof Model) {
            return [];
        }

        $record->loadMissing(['outgoingLinks.createdBy', 'incomingLinks.createdBy']);

        return resolve(RecordChips::class)->provenance($record, $customAttribute);
    }

    /**
     * The page that creates a record of the target entity, or null when the host registered no
     * resource with one: the picker offers create-new only where it can land somewhere.
     */
    public function getCreateUrl(): ?string
    {
        $entity = $this->getEntityConfiguration();

        return $entity instanceof EntityConfigurationData
            ? resolve(RecordChips::class)->createUrl($entity)
            : null;
    }

    public function getCreateLabel(): ?string
    {
        $entity = $this->getEntityConfiguration();

        if (! $entity instanceof EntityConfigurationData) {
            return null;
        }

        $label = __('custom-attributes::custom-attributes.record.create_new', ['entity' => $entity->getLabelSingular()]);

        return is_string($label) ? $label : null;
    }

    /**
     * Whether taking a record could take it away from another holder. A relationship whose far
     * end holds many never can, so the picker skips the round trip that asks.
     */
    public function checksHolderConflicts(): bool
    {
        $customAttribute = $this->getCustomAttributeDefinition();
        $definition = $customAttribute?->relationshipDefinition();

        if (! $customAttribute instanceof CustomAttribute || ! $definition instanceof CustomAttributeRelationship) {
            return false;
        }

        return resolve(CardinalityGuard::class)->endHoldsOne(
            $definition,
            $definition->writeEnd($customAttribute)->side->opposite(),
        );
    }

    /**
     * What the writer would refuse for one candidate, so the picker can confirm the move
     * inline instead of failing on save. The guard is the single source of that sentence.
     */
    #[ExposedLivewireMethod]
    #[Renderless]
    public function holderConflictFor(string $recordId): ?string
    {
        $customAttribute = $this->getCustomAttributeDefinition();
        $definition = $customAttribute?->relationshipDefinition();

        if (! $customAttribute instanceof CustomAttribute || ! $definition instanceof CustomAttributeRelationship) {
            return null;
        }

        $violations = resolve(CardinalityGuard::class)->violations(
            $definition,
            $definition->writeEnd($customAttribute),
            ($record = $this->getRecord()) instanceof Model ? $record->getKey() : null,
            [$recordId],
        );

        return $violations[0] ?? null;
    }
}
