<?php

declare(strict_types=1);

namespace Relaticle\ImportWizard\Data;

use App\Models\Company;
use App\Models\Opportunity;
use App\Models\People;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Relaticle\CustomAttributes\Facades\Entities;
use Relaticle\CustomAttributes\Models\CustomAttribute;
use Relaticle\ImportWizard\Enums\EntityLinkSource;
use Relaticle\ImportWizard\Enums\EntityLinkStorage;
use Relaticle\ImportWizard\Support\EntityLinkStorage\CustomAttributeValueStorage;
use Relaticle\ImportWizard\Support\EntityLinkStorage\EntityLinkStorageInterface;
use Relaticle\ImportWizard\Support\EntityLinkStorage\ForeignKeyStorage;
use Relaticle\ImportWizard\Support\EntityLinkStorage\MorphToManyStorage;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;

final class EntityLink extends Data
{
    /**
     * @param  string  $key  Unique identifier (e.g., 'company' or 'custom_attributes_linked_company')
     * @param  EntityLinkSource  $source  Where this link comes from (Relationship or CustomAttribute)
     * @param  string  $targetEntity  Entity alias (e.g., 'company', 'people')
     * @param  class-string<Model>  $targetModelClass  The target model class
     * @param  array<MatchableField>  $matchableFields  Fields that can match related records
     * @param  EntityLinkStorage  $storageType  How the link is persisted
     * @param  string  $label  Display label
     * @param  bool  $allowMultiple  Whether multiple values are allowed
     * @param  string|null  $foreignKey  FK column (for ForeignKey storage)
     * @param  string|null  $morphRelation  Relation name (for MorphToMany storage)
     * @param  string|null  $customAttributeCode  Custom attribute code (for CustomAttributeValue storage)
     * @param  array<string>  $guesses  Column name aliases for auto-mapping
     * @param  int|null  $sortOrder  Display order for custom attribute entity links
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
        public readonly ?string $customAttributeCode = null,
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
            customAttributeCode: $overrides['customAttributeCode'] ?? $this->customAttributeCode,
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

    public static function fromCustomAttribute(CustomAttribute $customAttribute): self
    {
        $targetEntity = $customAttribute->targetEntityType();

        throw_if($targetEntity === null, \InvalidArgumentException::class, "Record field has no relationship definition: {$customAttribute->code}");

        $modelClass = Relation::getMorphedModel($targetEntity);

        throw_if($modelClass === null, \InvalidArgumentException::class, "Unknown target entity: {$targetEntity}");

        return new self(
            key: "custom_attributes_{$customAttribute->code}",
            source: EntityLinkSource::CustomAttribute,
            targetEntity: $targetEntity,
            targetModelClass: $modelClass,
            matchableFields: self::getUniqueMatchableFieldsForEntity($modelClass),
            storageType: EntityLinkStorage::CustomAttributeValue,
            label: $customAttribute->name,
            allowMultiple: $customAttribute->allowsMultipleRecords(),
            customAttributeCode: $customAttribute->code,
            guesses: [
                $customAttribute->code,
                $customAttribute->name,
                strtolower($customAttribute->name),
                str_replace(' ', '_', strtolower($customAttribute->name)),
            ],
            sortOrder: $customAttribute->sort_order,
        );
    }

    public static function company(): self
    {
        return self::belongsTo('company', Company::class)
            ->matchableFields([
                MatchableField::id(),
                MatchableField::domain('custom_attributes_domains'),
                MatchableField::name(),
            ])
            ->foreignKey('company_id')
            ->guess([
                'company', 'company_name', 'company_domain', 'organization', 'account',
                'employer', 'company id', 'company_id',
            ]);
    }

    public static function contact(): self
    {
        return self::belongsTo('contact', People::class)
            ->matchableFields([
                MatchableField::id(),
                MatchableField::email('custom_attributes_emails'),
                MatchableField::phone('custom_attributes_phone_number'),
                MatchableField::name(),
            ])
            ->foreignKey('contact_id')
            ->label(__('import-wizard-new::fields.point_of_contact'))
            ->guess([
                'contact', 'contact_name', 'contact_email', 'person', 'person_email',
                'contact_id', 'person_id', 'people_id', 'point of contact', 'contact person',
            ]);
    }

    public static function polymorphicCompanies(): self
    {
        return self::morphToMany('companies', Company::class)
            ->matchableFields([
                MatchableField::id(),
                MatchableField::domain('custom_attributes_domains'),
                MatchableField::name(),
            ])
            ->guess([
                'company', 'companies', 'company_name', 'company_domain', 'company_id',
            ]);
    }

    public static function polymorphicPeople(): self
    {
        return self::morphToMany('people', People::class)
            ->matchableFields([
                MatchableField::id(),
                MatchableField::email('custom_attributes_emails'),
                MatchableField::phone('custom_attributes_phone_number'),
                MatchableField::name(),
            ])
            ->guess([
                'person', 'people', 'contact', 'contact_name', 'contact_email',
                'person_email', 'people_email', 'person_id',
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

    /**
     * @param  array<string>  $sampleValues
     */
    public function preferredMatcherFor(string $header, array $sampleValues = []): ?MatchableField
    {
        $headerMatcher = $this->matcherHintedByHeader($header);

        if ($headerMatcher instanceof MatchableField) {
            return $headerMatcher;
        }

        $valueMatcher = $this->matcherHintedByValues($sampleValues);

        if ($valueMatcher instanceof MatchableField) {
            return $valueMatcher;
        }

        return $this->getHighestPriorityMatcher();
    }

    private function matcherHintedByHeader(string $header): ?MatchableField
    {
        $words = explode(' ', $this->normalizeHeader($header));
        $lastWord = end($words);

        return match ($lastWord) {
            'email', 'emails' => $this->findMatcherContaining('email'),
            'domain', 'domains' => $this->findMatcherContaining('domain'),
            'phone', 'phones' => $this->findMatcherContaining('phone'),
            'id' => $this->getMatcher('id'),
            default => null,
        };
    }

    /**
     * @param  array<string>  $sampleValues
     */
    private function matcherHintedByValues(array $sampleValues): ?MatchableField
    {
        $items = [];

        foreach ($sampleValues as $value) {
            $parts = $this->allowMultiple ? explode(',', $value) : [$value];

            foreach ($parts as $part) {
                $trimmed = trim($part);

                if ($trimmed !== '') {
                    $items[] = $trimmed;
                }
            }
        }

        if ($items === []) {
            return null;
        }

        $total = count($items);
        $emailMatcher = $this->findMatcherContaining('email');

        if ($emailMatcher instanceof MatchableField) {
            $emailMatches = count(array_filter($items, fn (string $v): bool => filter_var($v, FILTER_VALIDATE_EMAIL) !== false));

            if ($emailMatches / $total >= 0.8) {
                return $emailMatcher;
            }
        }

        $domainMatcher = $this->findMatcherContaining('domain');

        if ($domainMatcher instanceof MatchableField) {
            $domainMatches = count(array_filter($items, $this->looksLikeDomain(...)));

            if ($domainMatches / $total >= 0.8) {
                return $domainMatcher;
            }
        }

        return null;
    }

    private function findMatcherContaining(string $needle): ?MatchableField
    {
        return array_find(
            $this->matchableFields,
            fn (MatchableField $matcher): bool => str_contains($matcher->field, $needle),
        );
    }

    private function looksLikeDomain(string $value): bool
    {
        return (bool) preg_match(
            '/^(?:https?:\/\/)?(?:www\.)?[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)*\.[a-z]{2,}(?:\/.*)?$/i',
            $value,
        );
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

    public function matchesHeader(string $header, bool $byNameOnly = false): bool
    {
        $normalized = $this->normalizeHeader($header);

        $candidates = $byNameOnly ? [$this->key, $this->label] : array_merge([$this->key, $this->label], $this->guesses);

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

    public function isCustomAttributeValue(): bool
    {
        return $this->storageType === EntityLinkStorage::CustomAttributeValue;
    }

    public function isFromRelationship(): bool
    {
        return $this->source === EntityLinkSource::Relationship;
    }

    public function isFromCustomAttribute(): bool
    {
        return $this->source === EntityLinkSource::CustomAttribute;
    }

    public function getStorageStrategy(): EntityLinkStorageInterface
    {
        return self::$storageStrategies[$this->storageType->value] ??= match ($this->storageType) {
            EntityLinkStorage::ForeignKey => new ForeignKeyStorage,
            EntityLinkStorage::MorphToMany => new MorphToManyStorage,
            EntityLinkStorage::CustomAttributeValue => new CustomAttributeValueStorage,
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
                MatchableField::domain('custom_attributes_domains'),
                MatchableField::name(),
            ],
            People::class => [
                MatchableField::id(),
                MatchableField::email('custom_attributes_emails'),
                MatchableField::name(),
            ],
            default => [
                MatchableField::id(),
            ],
        };
    }
}
