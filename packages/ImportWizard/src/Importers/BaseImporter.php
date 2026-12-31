<?php

declare(strict_types=1);

namespace Relaticle\ImportWizard\Importers;

use App\Enums\CustomAttributeType;
use App\Models\CustomAttribute;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Relaticle\CustomAttributes\CustomAttributes as CustomAttributesWrites;
use Relaticle\CustomAttributes\Data\RecordLinkPayload;
use Relaticle\CustomAttributes\Enums\WriteSource;
use Relaticle\CustomAttributes\Models\Contracts\HasCustomAttributes;
use Relaticle\CustomAttributes\Models\CustomAttributeOption;
use Relaticle\CustomAttributes\Models\CustomAttributeRelationship;
use Relaticle\CustomAttributes\Services\Relationships\LinkReader;
use Relaticle\CustomAttributes\Services\Relationships\LinkWriter;
use Relaticle\CustomAttributes\Services\ValidationService;
use Relaticle\CustomAttributes\Support\ImportDataStorage;
use Relaticle\ImportWizard\Data\EntityLink;
use Relaticle\ImportWizard\Data\ImportField;
use Relaticle\ImportWizard\Data\ImportFieldCollection;
use Relaticle\ImportWizard\Data\MatchableField;
use Relaticle\ImportWizard\Importers\Contracts\ImporterContract;

/**
 * Base class for entity importers.
 *
 * Provides shared functionality and optional helper methods for common operations.
 * Each concrete importer can use these helpers or implement custom logic.
 */
abstract class BaseImporter implements ImporterContract
{
    private ?ImportFieldCollection $allFieldsCache = null;

    /** @var EloquentCollection<int, CustomAttribute>|null */
    private ?EloquentCollection $entityCustomAttributesCache = null;

    /** @var array<string, EntityLink>|null */
    private ?array $entityLinksCache = null;

    private ?Workspace $workspaceCache = null;

    public function __construct(
        protected readonly string $workspaceId,
    ) {}

    public function getWorkspaceId(): string
    {
        return $this->workspaceId;
    }

    public function getWorkspace(): ?Workspace
    {
        return $this->workspaceCache ??= Workspace::query()->find($this->workspaceId);
    }

    /**
     * Get all fields including custom attributes, excluding Record-type fields.
     *
     * Record-type custom attributes are excluded because they appear in entityLinks() instead.
     * Results are cached for the lifetime of this importer instance.
     */
    public function allFields(): ImportFieldCollection
    {
        return $this->allFieldsCache ??= $this->fields()->merge($this->customAttributes());
    }

    /**
     * Get all entity links (hardcoded relationships + Record-type custom attributes).
     *
     * This unifies relationship definitions and Record custom attributes into a single
     * collection for consistent handling in the UI and import process.
     * Results are cached for the lifetime of this importer instance.
     *
     * @return array<string, EntityLink>
     */
    public function entityLinks(): array
    {
        if ($this->entityLinksCache !== null) {
            return $this->entityLinksCache;
        }

        $links = $this->defineEntityLinks();

        foreach ($this->linkCustomAttributes() as $customAttribute) {
            $link = EntityLink::fromCustomAttribute($customAttribute);
            $links[$link->key] = $link;
        }

        return $this->entityLinksCache = $links;
    }

    /**
     * Define hardcoded entity links for this importer.
     *
     * Override in child classes to define entity-specific relationships.
     *
     * @return array<string, EntityLink>
     */
    protected function defineEntityLinks(): array
    {
        return [];
    }

    /**
     * The fields that link records rather than hold a value. Two field types do that, so
     * the slot is what identifies them, never the type key.
     *
     * @return EloquentCollection<int, CustomAttribute>
     */
    protected function linkCustomAttributes(): EloquentCollection
    {
        return $this->entityCustomAttributes()
            ->filter(fn (CustomAttribute $field): bool => $field->relationshipDefinition() instanceof CustomAttributeRelationship);
    }

    /**
     * @return EloquentCollection<int, CustomAttribute>
     */
    protected function entityCustomAttributes(): EloquentCollection
    {
        return $this->entityCustomAttributesCache ??= CustomAttribute::query()
            ->withoutGlobalScopes()
            ->where('tenant_id', $this->workspaceId)
            ->where('entity_type', $this->entityName())
            ->active()
            ->with('options')
            ->withRelationshipDefinition()
            ->orderBy('sort_order')
            ->get();
    }

    /**
     * Get fields that can be used to match imported rows to existing records.
     *
     * Override in child classes to specify entity-specific matching fields.
     *
     * @return array<MatchableField>
     */
    public function matchableFields(): array
    {
        return [
            MatchableField::id(),
        ];
    }

    /**
     * Prepare data for saving to the database.
     *
     * Base implementation strips the ID field and passes through other data.
     * Override this to add custom data transformations.
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  &$context
     * @return array<string, mixed>
     */
    public function prepareForSave(array $data, ?Model $existing, array &$context): array
    {
        unset($data['id']);

        return $data;
    }

    /**
     * Perform post-save operations.
     *
     * Base implementation does nothing. Override for relationship syncing, etc.
     *
     * @param  array<string, mixed>  $context
     */
    public function afterSave(Model $record, array $context): void
    {
        $this->saveCustomAttributeValues($record);
    }

    /**
     * Get custom attributes for this entity as ImportField objects.
     *
     * Excludes Record-type custom attributes since they appear in entityLinks() instead.
     * Eager loads options for choice fields.
     */
    protected function customAttributes(): ImportFieldCollection
    {
        $customAttributes = $this->entityCustomAttributes()
            ->reject(fn (CustomAttribute $field): bool => $field->relationshipDefinition() instanceof CustomAttributeRelationship || $field->settings->read_only);

        $validationService = resolve(ValidationService::class);

        $fields = $customAttributes->map(function (CustomAttribute $customAttribute) use ($validationService): ImportField {
            // For multi-value arbitrary fields (email, phone), use item-level rules
            // since CSV values are strings that may be comma-separated
            $isMultiChoiceArbitrary = $customAttribute->typeData->dataType->isMultiChoiceField()
                && $customAttribute->typeData->acceptsArbitraryValues;

            $rules = $isMultiChoiceArbitrary
                ? $validationService->getItemValidationRules($customAttribute)
                : $validationService->getValidationRules($customAttribute);

            // Filter out object rules (like UniqueCustomAttributeValue) for import preview
            $importRules = array_filter($rules, is_string(...));

            // Load options for real choice fields (not email/phone which accept arbitrary values)
            $options = $this->shouldLoadOptions($customAttribute)
                ? $customAttribute->options->map(fn (CustomAttributeOption $o): array => ['label' => $o->name, 'value' => $o->name])->all()
                : null;

            return ImportField::make("custom_attributes_{$customAttribute->code}")
                ->label($customAttribute->name)
                ->guess($this->buildCustomAttributeGuesses($customAttribute->code, $customAttribute->name))
                ->rules($importRules)
                ->asCustomAttribute()
                ->type($customAttribute->typeData->dataType)
                ->icon(CustomAttributeType::tryFrom($customAttribute->type)?->icon())
                ->sortOrder($customAttribute->sort_order)
                ->acceptsArbitraryValues($customAttribute->typeData->acceptsArbitraryValues)
                ->options($options)
                ->maxValues($customAttribute->maxValues());
        });

        return new ImportFieldCollection($fields->all());
    }

    private function shouldLoadOptions(CustomAttribute $customAttribute): bool
    {
        return $customAttribute->typeData->dataType->isChoiceField()
            && ! $customAttribute->typeData->acceptsArbitraryValues;
    }

    /**
     * @return array<string>
     */
    private function buildCustomAttributeGuesses(string $code, string $name): array
    {
        $guesses = [$code, $name];

        $singularCode = Str::singular($code);
        if ($singularCode !== $code) {
            $guesses[] = $singularCode;
        }

        $singularName = Str::singular($name);
        if ($singularName !== $name) {
            $guesses[] = $singularName;
        }

        return $guesses;
    }

    /**
     * Initialize a new record with workspace and creator.
     *
     * Call this in prepareForSave when the record is new.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function initializeNewRecordData(array $data, ?string $creatorId = null): array
    {
        $data['workspace_id'] = $this->workspaceId;
        $data['creator_id'] = $creatorId;

        return $data;
    }

    protected function saveCustomAttributeValues(Model $record): void
    {
        $workspace = $this->getWorkspace();

        if (! $workspace instanceof Workspace || ! $record instanceof HasCustomAttributes) {
            return;
        }

        CustomAttributesWrites::writing(WriteSource::Import, function () use ($record, $workspace): void {
            // Only the attributes the file maps. One it leaves out keeps its value.
            $values = $this->writeLinks($record, ImportDataStorage::pull($record));

            if ($values === []) {
                return;
            }

            $record->loadMissing('customAttributeValues.customAttribute.options');

            CustomAttribute::query()
                ->forMorphEntity($record::class)
                ->whereIn('code', array_keys($values))
                ->with('options')
                ->orderBy('sort_order')
                ->get()
                ->each(static fn (CustomAttribute $attribute) => $record->saveCustomAttributeValue($attribute, $values[$attribute->code], $workspace));
        }, actor: CustomAttributesWrites::writeContext()->actor);
    }

    /**
     * A file is the caller's statement of what the record links to, so a target held
     * elsewhere moves instead of failing the row.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function writeLinks(Model $record, array $data): array
    {
        foreach ($this->linkCustomAttributes() as $field) {
            if (! array_key_exists($field->code, $data)) {
                continue;
            }

            $ids = RecordLinkPayload::fromValue($data[$field->code])->ids;

            unset($data[$field->code]);

            if ($field->allowsMultipleRecords() && ! $record->wasRecentlyCreated) {
                $ids = [...resolve(LinkReader::class)->orderedIdsFor($record, $field), ...$ids];
            }

            resolve(LinkWriter::class)->apply($record, $field, $ids, array_map(strval(...), $ids));
        }

        return $data;
    }

    /**
     * @param  array<string>  $mappedFields
     */
    public function getMatchFieldForMappedColumns(array $mappedFields): ?MatchableField
    {
        return collect($this->matchableFields())
            ->sortByDesc(fn (MatchableField $field): int => $field->priority)
            ->first(fn (MatchableField $field): bool => in_array($field->field, $mappedFields, true));
    }
}
