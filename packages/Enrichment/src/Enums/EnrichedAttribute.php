<?php

declare(strict_types=1);

namespace Relaticle\Enrichment\Enums;

use App\Enums\CustomAttributeType;
use App\Models\CustomAttribute;

enum EnrichedAttribute: string
{
    case CompanyDescription = 'company.description';
    case CompanyIndustry = 'company.industry';
    case CompanyLocation = 'company.location';
    case CompanyEmployeeRange = 'company.employee_range';
    case CompanyFoundedYear = 'company.founded_year';
    case CompanyRevenueRange = 'company.revenue_range';
    case PersonDescription = 'people.description';
    case PersonLocation = 'people.location';

    /** @return list<self> */
    public static function of(string $entityType): array
    {
        return array_values(array_filter(self::cases(), static fn (self $attribute): bool => $attribute->entityType() === $entityType));
    }

    public static function marks(CustomAttribute $attribute): bool
    {
        return self::inSet($attribute) || self::written($attribute);
    }

    public static function inSet(CustomAttribute $attribute): bool
    {
        return $attribute->isSystemDefined()
            && in_array($attribute->code, array_map(static fn (self $enriched): string => $enriched->code(), self::of((string) $attribute->entity_type)), true);
    }

    // The built-in attributes a lookup writes, such as LinkedIn.
    public static function written(CustomAttribute $attribute): bool
    {
        return in_array($attribute->code, EnrichmentKind::forEntityType((string) $attribute->entity_type)?->attributeTargets() ?? [], true);
    }

    public function kind(): EnrichmentKind
    {
        return str_starts_with($this->value, 'company.') ? EnrichmentKind::CompaniesProfile : EnrichmentKind::PeopleLinkedIn;
    }

    public function entityType(): string
    {
        return $this->kind()->entityType();
    }

    public function code(): string
    {
        return substr($this->value, strpos($this->value, '.') + 1);
    }

    public function field(): EnrichmentField
    {
        return match ($this) {
            self::CompanyDescription => EnrichmentField::Description,
            self::CompanyIndustry => EnrichmentField::Industry,
            self::CompanyLocation, self::PersonLocation => EnrichmentField::Location,
            self::CompanyEmployeeRange => EnrichmentField::EmployeeRange,
            self::CompanyFoundedYear => EnrichmentField::FoundedYear,
            self::CompanyRevenueRange => EnrichmentField::RevenueRange,
            self::PersonDescription => EnrichmentField::Headline,
        };
    }

    public function type(): CustomAttributeType
    {
        return match ($this) {
            self::CompanyDescription => CustomAttributeType::TEXTAREA,
            self::CompanyEmployeeRange, self::CompanyRevenueRange => CustomAttributeType::SELECT,
            self::CompanyFoundedYear => CustomAttributeType::NUMBER,
            self::CompanyIndustry, self::CompanyLocation, self::PersonDescription, self::PersonLocation => CustomAttributeType::TEXT,
        };
    }

    public function label(?string $locale = null): string
    {
        return __("enrichment::enrichment.attributes.{$this->code()}", locale: $locale);
    }

    /** @return list<string> */
    public function options(): array
    {
        return $this === self::CompanyEmployeeRange ? array_column(EmployeeRange::cases(), 'value') : [];
    }

    // Providers name revenue ranges in their own words, so an unseen range becomes an option.
    public function addsOptions(): bool
    {
        return $this === self::CompanyRevenueRange;
    }
}
