<?php

declare(strict_types=1);

namespace Relaticle\ImportWizard\Livewire\Steps;

use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Support\Enums\Width;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Livewire\Attributes\Computed;
use Livewire\Component;
use Relaticle\ImportWizard\Data\ColumnData;
use Relaticle\ImportWizard\Data\EntityLink;
use Relaticle\ImportWizard\Data\ImportField;
use Relaticle\ImportWizard\Data\ImportFieldCollection;
use Relaticle\ImportWizard\Data\MatchableField;
use Relaticle\ImportWizard\Enums\ImportEntityType;
use Relaticle\ImportWizard\Enums\ImportStatus;
use Relaticle\ImportWizard\Importers\BaseImporter;
use Relaticle\ImportWizard\Livewire\Concerns\WithImportStore;
use Relaticle\ImportWizard\Support\DataTypeInferencer;

final class MappingStep extends Component implements HasActions, HasForms
{
    use InteractsWithActions;
    use InteractsWithForms;
    use WithImportStore;

    /** @var array<string, array<string, mixed>> */
    public array $columns = [];

    private ?BaseImporter $importer = null;

    public function mount(string $storeId, ImportEntityType $entityType): void
    {
        $this->mountWithImportStore($storeId, $entityType);
        $this->loadMappings();

        if ($this->columns === []) {
            $this->autoMap();
        }
    }

    public function render(): View
    {
        return view('import-wizard-new::livewire.steps.mapping-step', [
            'headers' => $this->headers(),
            'rowCount' => $this->rowCount(),
        ]);
    }

    #[Computed]
    public function allFields(): ImportFieldCollection
    {
        return $this->getImporter()->allFields();
    }

    /** @return array<string, EntityLink> */
    #[Computed]
    public function entityLinks(): array
    {
        return $this->getImporter()->entityLinks();
    }

    #[Computed]
    public function unmappedRequired(): ImportFieldCollection
    {
        $mappedFieldKeys = $this->mappedFieldKeys();

        return $this->allFields()->filter(
            fn (ImportField $field): bool => $field->required && ! in_array($field->key, $mappedFieldKeys, true)
        );
    }

    #[Computed]
    public function hasEntityLinks(): bool
    {
        return $this->entityLinks() !== [];
    }

    /** @return list<string> */
    #[Computed]
    public function mappedFieldKeys(): array
    {
        /** @var list<string> */
        return collect($this->columns)
            ->filter(fn (array $m): bool => ($m['entityLink'] ?? null) === null)
            ->pluck('target')
            ->values()
            ->all();
    }

    public function isMapped(string $source): bool
    {
        return isset($this->columns[$source]);
    }

    public function isTargetMapped(string $target): bool
    {
        return collect($this->columns)
            ->contains(fn (array $m): bool => $m['target'] === $target && ($m['entityLink'] ?? null) === null);
    }

    public function getMapping(string $source): ?ColumnData
    {
        if (! isset($this->columns[$source])) {
            return null;
        }

        return ColumnData::from($this->columns[$source]);
    }

    public function getSourceForTarget(string $target): ?string
    {
        return collect($this->columns)
            ->filter(fn (array $m): bool => $m['target'] === $target && ($m['entityLink'] ?? null) === null)
            ->keys()
            ->first();
    }

    public function getFieldForSource(string $source): ?ImportField
    {
        $mapping = $this->getMapping($source);

        if (! $mapping instanceof ColumnData || $mapping->isEntityLinkMapping()) {
            return null;
        }

        return $this->allFields()->getByKey($mapping->target);
    }

    /** @return array{linkKey: string, link: EntityLink, matcherKey: string}|null */
    public function getEntityLinkForSource(string $source): ?array
    {
        $mapping = $this->getMapping($source);

        if (! $mapping instanceof ColumnData || $mapping->isFieldMapping()) {
            return null;
        }

        $link = $this->entityLinks()[$mapping->entityLink] ?? null;

        if ($link === null) {
            return null;
        }

        return ['linkKey' => $mapping->entityLink, 'link' => $link, 'matcherKey' => $mapping->target];
    }

    /** @return array<string, array<int, string>> */
    #[Computed]
    public function previews(): array
    {
        $rows = $this->store()->query()
            ->limit(50)
            ->get()
            ->pluck('raw_data');

        return collect($this->headers())
            ->mapWithKeys(fn (string $header): array => [
                $header => $rows->map(fn (Collection $data): string => (string) ($data[$header] ?? ''))->all(),
            ])
            ->all();
    }

    /** @return array<string> */
    public function previewValues(string $column, int $limit = 5): array
    {
        return array_slice($this->previews[$column] ?? [], 0, $limit);
    }

    public function canProceed(): bool
    {
        return $this->unmappedRequired()->isEmpty();
    }

    public function autoMap(): void
    {
        $this->autoMapByHeaders();
        $this->autoMapEntityLinks();
        $this->inferDataTypes();
    }

    private function autoMapByHeaders(): void
    {
        $headers = $this->headers();
        $allFields = $this->allFields();

        foreach ($headers as $header) {
            if ($this->isMapped($header)) {
                continue;
            }

            $field = $allFields->guessFor($header);
            if ($field instanceof ImportField && ! $this->isTargetMapped($field->key)) {
                $this->columns[$header] = ColumnData::toField($header, $field->key)->toArray();
            }
        }
    }

    private function autoMapEntityLinks(): void
    {
        foreach ([true, false] as $byNameOnly) {
            $this->autoMapEntityLinksBy($byNameOnly);
        }
    }

    private function autoMapEntityLinksBy(bool $byNameOnly): void
    {
        $headers = $this->headers();
        $entityLinks = $this->entityLinks();

        foreach ($entityLinks as $linkKey => $entityLink) {
            if ($this->isEntityLinkMapped($linkKey)) {
                continue;
            }

            foreach ($headers as $header) {
                if ($this->isMapped($header)) {
                    continue;
                }

                if ($entityLink->matchesHeader($header, $byNameOnly)) {
                    $matcher = $entityLink->preferredMatcherFor($header, $this->previewValues($header, 10));
                    if ($matcher !== null) {
                        $this->columns[$header] = ColumnData::toEntityLink(
                            $header,
                            $matcher->field,
                            $linkKey,
                        )->toArray();
                        break;
                    }
                }
            }
        }
    }

    public function isEntityLinkMapped(string $linkKey): bool
    {
        return collect($this->columns)
            ->contains(fn (array $m): bool => ($m['entityLink'] ?? null) === $linkKey);
    }

    /** @return array<string, list<string>> */
    public function getMappedEntityLinkMatchers(): array
    {
        /** @var array<string, list<string>> */
        return collect($this->columns)
            ->filter(fn (array $m): bool => ($m['entityLink'] ?? null) !== null)
            ->groupBy(fn (array $m): string => $m['entityLink'])
            ->map(fn (Collection $group): array => $group->pluck('target')->values()->all())
            ->all();
    }

    private function inferDataTypes(): void
    {
        $headers = $this->headers();
        $inferencer = new DataTypeInferencer(
            entityName: $this->entityType->value,
            workspaceId: $this->import()->workspace_id,
        );
        $allFields = $this->allFields();

        foreach ($headers as $header) {
            if ($this->isMapped($header)) {
                continue;
            }

            $values = $this->previewValues($header, 10);
            $result = $inferencer->infer($values);

            if ($result->confidence >= 0.8) {
                $suggestedField = array_find(
                    $result->suggestedFields,
                    fn (string $fieldKey): bool => $allFields->hasKey($fieldKey) && ! $this->isTargetMapped($fieldKey)
                );

                if ($suggestedField !== null) {
                    $this->columns[$header] = ColumnData::toField($header, $suggestedField)->toArray();
                }
            }
        }
    }

    public function mapToField(string $source, string $target): void
    {
        if ($target === '') {
            unset($this->columns[$source]);

            return;
        }

        if (! $this->isTargetMapped($target)) {
            $this->columns[$source] = ColumnData::toField($source, $target)->toArray();
        }
    }

    public function mapToEntityLink(string $source, string $matcherKey, string $entityLinkKey): void
    {
        $this->columns[$source] = ColumnData::toEntityLink($source, $matcherKey, $entityLinkKey)->toArray();
    }

    public function unmapColumn(string $source): void
    {
        unset($this->columns[$source]);
    }

    public function continueAction(): Action
    {
        $needsConfirmation = ! $this->hasMatchableFieldMapped();

        $action = Action::make('continue')
            ->label(__('import-wizard-new::actions.continue.label'))
            ->color('primary')
            ->disabled(fn (): bool => ! $this->canProceed())
            ->action(function (): void {
                $this->saveMappings();
                $this->import()->update(['status' => ImportStatus::Reviewing]);
                $this->dispatch('completed');
            });

        if ($needsConfirmation) {
            $action
                ->requiresConfirmation()
                ->modalWidth(Width::Large)
                ->modalIcon('lucide-triangle-exclamation-point')
                ->modalIconColor('warning')
                ->modalHeading(__('import-wizard-new::actions.continue.heading'))
                ->modalDescription($this->buildMatchWarningDescription())
                ->modalSubmitActionLabel(__('import-wizard-new::actions.continue.submit'))
                ->modalCancelActionLabel(__('import-wizard-new::actions.continue.back'));
        }

        return $action;
    }

    public function hasMatchableFieldMapped(): bool
    {
        $matchableFields = collect($this->getImporter()->matchableFields())
            ->reject(fn (MatchableField $field): bool => $field->isCreate());

        if ($matchableFields->isEmpty()) {
            return true;
        }

        $mappedKeys = $this->mappedFieldKeys();

        return $matchableFields
            ->contains(fn (MatchableField $field): bool => in_array($field->field, $mappedKeys, true));
    }

    private function buildMatchWarningDescription(): string
    {
        $matchableFields = collect($this->getImporter()->matchableFields())
            ->reject(fn (MatchableField $field): bool => $field->isCreate())
            ->sortByDesc(fn (MatchableField $field): int => $field->priority);

        $fieldLabels = $matchableFields
            ->map(fn (MatchableField $field): string => $field->label)
            ->values()
            ->all();

        $entityLabel = $this->entityType->label();
        $fieldList = implode(__('import-wizard-new::actions.continue.or'), $fieldLabels);

        return __('import-wizard-new::actions.continue.warning', ['entity' => $entityLabel, 'fields' => $fieldList]);
    }

    private function saveMappings(): void
    {
        $mappings = collect($this->columns)
            ->map(fn (array $data): ColumnData => ColumnData::from($data))
            ->values();

        $this->import()->setColumnMappings($mappings);
    }

    private function loadMappings(): void
    {
        $this->columns = $this->import()->columnMappings()
            ->keyBy('source')
            ->map(fn (ColumnData $m): array => $m->toArray())
            ->all();
    }

    private function getImporter(): BaseImporter
    {
        return $this->importer ??= $this->import()->getImporter();
    }
}
