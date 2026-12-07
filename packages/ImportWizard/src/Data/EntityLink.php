<?php

declare(strict_types=1);

namespace Relaticle\ImportWizard\Data;

use App\Models\Company;
use App\Models\Opportunity;
use App\Models\People;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Relaticle\CustomAttributes\Facades\Entities;
use Relaticle\CustomAttributes\Models\CustomField;
use Relaticle\ImportWizard\Enums\EntityLinkSource;
use Relaticle\ImportWizard\Enums\EntityLinkStorage;
use Relaticle\ImportWizard\Support\EntityLinkStorage\CustomFieldValueStorage;
use Relaticle\ImportWizard\Support\EntityLinkStorage\EntityLinkStorageInterface;
use Relaticle\ImportWizard\Support\EntityLinkStorage\ForeignKeyStorage;
use Relaticle\ImportWizard\Support\EntityLinkStorage\MorphToManyStorage;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;

final class EntityLink extends Data
{
    /**
     * @param  string  $key  Unique identifier (e.g., 'company' or 'custom_fields_linked_company')
     * @param  EntityLinkSource  $source  Where this link comes from (Relationship or CustomField)
     * @param  string  $targetEntity  Entity alias (e.g., 'company', 'people')
     * @param  class-string<Model>  $targetModelClass  The target model class
     * @param  array<MatchableField>  $matchableFields  Fields that can match related records
     * @param  EntityLinkStorage  $storageType  How the link is persisted
     * @param  string  $label  Display label
     * @param  bool  $allowMultiple  Whether multiple values are allowed
     * @param  string|null  $foreignKey  FK column (for ForeignKey storage)
     * @param  string|null  $morphRelation  Relation name (for MorphToMany storage)
     * @param  string|null  $customFieldCode  Custom field code (for CustomFieldValue storage)
     * @param  array<string>  $guesses  Column name aliases for auto-mapping
     * @param  int|null  $sortOrder  Display order for custom field entity links
     */
    public function __construct(
        public readonly string $key,
        public readonly EntityLinkSource $source,
        public readonly string $targetEntity,
        public readonly string $targetModelClass,
        #[DataCollectionOf(MatchableField::class)]
        public readonly array $matchableFields = [],
        public readonly EntityLinkStorage $storageType = EntityLinkStorage::ForeignKey,
        public readonly string $label = '',
        public readonly bool $allowMultiple = false,
        public readonly ?string $foreignKey = null,
        public readonly ?string $morphRelation = null,
        public readonly ?string $customFieldCode = null,
        public readonly array $guesses = [],
        public readonly ?int $sortOrder = null,
    ) {}

    /** @var array<string, EntityLinkStorageInterface> */
    private static array $storageStrategies = [];

    /** @param  array<string, mixed>  $overrides */
    private function cloneWith(array $overrides): self
    {
        return new self(
            key: $overrides['key'] ?? $this->key,
            source: $overrides['source'] ?? $this->source,
            targetEntity: $overrides['targetEntity'] ?? $this->targetEntity,
            targetModelClass: $overrides['targetModelClass'] ?? $this->targetModelClass,
            matchableFields: $overrides['matchableFields'] ?? $this->matchableFields,
            storageType: $overrides['storageType'] ?? $this->storageType,
            label: $overrides['label'] ?? $this->label,
            allowMultiple: $overrides['allowMultiple'] ?? $this->allowMultiple,
            foreignKey: $overrides['foreignKey'] ?? $this->foreignKey,
            morphRelation: $overrides['morphRelation'] ?? $this->morphRelation,
            customFieldCode: $overrides['customFieldCode'] ?? $this->customFieldCode,
            guesses: $overrides['guesses'] ?? $this->guesses,
            sortOrder: $overrides['sortOrder'] ?? $this->sortOrder,
        );
    }

    /** @param  class-string<Model>  $modelClass */
    public static function belongsTo(string $name, string $modelClass): self
    {
        return new self(
            key: $name,
            source: EntityLinkSource::Relationship,
            targetEntity: self::getEntityAliasForModel($modelClass),
            targetModelClass: $modelClass,
            storageType: EntityLinkStorage::ForeignKey,
            label: __("import-wizard-new::fields.links.{$name}"),
        );
    }

    /** @param  class-string<Model>  $modelClass */
    public static function morphToMany(string $name, string $modelClass): self
    {
        return new self(
            key: $name,
            source: EntityLinkSource::Relationship,
            targetEntity: self::getEntityAliasForModel($modelClass),
            targetModelClass: $modelClass,
            storageType: EntityLinkStorage::MorphToMany,
            label: __("import-wizard-new::fields.links.{$name}"),
            allowMultiple: true,
            morphRelation: $name,
        );
    }

    public static function fromCustomField(CustomField $customField): self
    {
        $targetEntity = $customField->targetEntityType();

        throw_if($targetEntity === null, \InvalidArgumentException::class, "Record field has no relationship definition: {$customField->code}");

        $modelClass = Relation::getMorphedModel($targetEntity);

        throw_if($modelClass === null, \InvalidArgumentException::class, "Unknown target entity: {$targetEntity}");

        return new self(
            key: "custom_fields_{$customField->code}",
            source: EntityLinkSource::CustomField,
            targetEntity: $targetEntity,
            targetModelClass: $modelClass,
            matchableFields: self::getUniqueMatchableFieldsForEntity($modelClass),
            storageType: EntityLinkStorage::CustomFieldValue,
            label: $customField->name,
            allowMultiple: $customField->allowsMultipleRecords(),
            customFieldCode: $customField->code,
            guesses: [
                $customField->code,
                $customField->name,
                strtolower($customField->name),
                str_replace(' ', '_', strtolower($customField->name)),
            ],
            sortOrder: $customField->sort_order,
        );
    }

    public static function company(): self
    {
        return self::belongsTo('company', Company::class)
            ->matchableFields([
                MatchableField::id(),
                MatchableField::domain('custom_fields_domains'),
                MatchableField::name(),
            ])
            ->foreignKey('company_id')
            ->guess([
                'company', 'company_name', 'organization', 'account',
                'employer', 'company id', 'company_id',
            ]);
    }

    public static function contact(): self
    {
        return self::belongsTo('contact', People::class)
            ->matchableFields([
                MatchableField::id(),
                MatchableField::email('custom_fields_emails'),
                MatchableField::phone('custom_fields_phone_number'),
                MatchableField::name(),
            ])
            ->foreignKey('contact_id')
            ->label(__('import-wizard-new::fields.point_of_contact'))
            ->guess([
                'contact', 'contact_name', 'person', 'contact_id',
                'person_id', 'people_id', 'point of contact', 'contact person',
            ]);
    }

    public static function polymorphicCompanies(): self
    {
        return self::morphToMany('companies', Company::class)
            ->matchableFields([
                MatchableField::id(),
                MatchableField::domain('custom_fields_domains'),
                MatchableField::name(),
            ])
            ->guess([
                'company', 'companies', 'company_name', 'company_id',
            ]);
    }

    public static function polymorphicPeople(): self
    {
        return self::morphToMany('people', People::class)
            ->matchableFields([
                MatchableField::id(),
                MatchableField::email('custom_fields_emails'),
                MatchableField::phone('custom_fields_phone_number'),
                MatchableField::name(),
            ])
            ->guess([
                'person', 'people', 'contact', 'contact_name', 'person_id',
            ]);
    }

    public static function polymorphicOpportunities(): self
    {
        return self::morphToMany('opportunities', Opportunity::class)
            ->matchableFields([
                MatchableField::id(),
            ])
            ->guess([
                'opportunity', 'opportunities', 'deal', 'opportunity_id',
            ]);
    }

    /** @param  array<MatchableField>  $matchableFields */
    public function matchableFields(array $matchableFields): self
    {
        return $this->cloneWith(['matchableFields' => $matchableFields]);
    }

    public function foreignKey(string $foreignKey): self
    {
        return $this->cloneWith(['foreignKey' => $foreignKey]);
    }

    public function morphRelation(string $relation): self
    {
        return $this->cloneWith(['morphRelation' => $relation]);
    }

    /** @param  array<string>  $guesses */
    public function guess(array $guesses): self
    {
        return $this->cloneWith(['guesses' => $guesses]);
    }

    public function label(string $label): self
    {
        return $this->cloneWith(['label' => $label]);
    }

    public function getHighestPriorityMatcher(): ?MatchableField
    {
        if ($this->matchableFields === []) {
            return null;
        }

        return collect($this->matchableFields)
            ->sortByDesc(fn (MatchableField $field): int => $field->priority)
            ->first();
    }

    public function getMatcher(string $field): ?MatchableField
    {
        return collect($this->matchableFields)
            ->first(fn (MatchableField $m): bool => $m->field === $field);
    }

    /** @return list<string> */
    public function lookupValues(MatchableField $matcher, string $cell): array
    {
        if (! $this->allowMultiple || ! $matcher->multiValue) {
            return [trim($cell)];
        }

        return array_values(array_unique(array_filter(
            array_map(trim(...), explode(',', $cell)),
            fn (string $part): bool => $part !== '',
        )));
    }

    public function matchesHeader(string $header): bool
    {
        $normalized = $this->normalizeHeader($header);

        $candidates = array_merge([$this->key, $this->label], $this->guesses);

        return array_any($candidates, fn (string $candidate): bool => $this->normalizeHeader($candidate) === $normalized);
    }

    private function normalizeHeader(string $value): string
    {
        return str($value)->lower()->replace(['-', '_'], ' ')->squish()->toString();
    }

    public function icon(): string
    {
        return Entities::getEntity($this->targetEntity)?->getIcon() ?? 'lucide-link';
    }

    public function isForeignKey(): bool
    {
        return $this->storageType === EntityLinkStorage::ForeignKey;
    }

    public function isMorphToMany(): bool
    {
        return $this->storageType === EntityLinkStorage::MorphToMany;
    }

    public function isCustomFieldValue(): bool
    {
        return $this->storageType === EntityLinkStorage::CustomFieldValue;
    }

    public function isFromRelationship(): bool
    {
        return $this->source === EntityLinkSource::Relationship;
    }

    public function isFromCustomField(): bool
    {
        return $this->source === EntityLinkSource::CustomField;
    }

    public function getStorageStrategy(): EntityLinkStorageInterface
    {
        return self::$storageStrategies[$this->storageType->value] ??= match ($this->storageType) {
            EntityLinkStorage::ForeignKey => new ForeignKeyStorage,
            EntityLinkStorage::MorphToMany => new MorphToManyStorage,
            EntityLinkStorage::CustomFieldValue => new CustomFieldValueStorage,
        };
    }

    /** @param  class-string<Model>  $modelClass */
    private static function getEntityAliasForModel(string $modelClass): string
    {
        return match ($modelClass) {
            Company::class => 'company',
            People::class => 'people',
            Opportunity::class => 'opportunity',
            default => (new $modelClass)->getMorphClass(),
        };
    }

    /**
     * @param  class-string<Model>  $modelClass
     * @return array<MatchableField>
     */
    private static function getUniqueMatchableFieldsForEntity(string $modelClass): array
    {
        return match ($modelClass) {
            Company::class => [
                MatchableField::id(),
                MatchableField::domain('custom_fields_domains'),
                MatchableField::name(),
            ],
            People::class => [
                MatchableField::id(),
                MatchableField::email('custom_fields_emails'),
                MatchableField::name(),
            ],
            default => [
                MatchableField::id(),
            ],
        };
    }
}
