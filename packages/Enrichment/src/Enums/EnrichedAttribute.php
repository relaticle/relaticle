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

    // Built-in attributes enrichment also writes, so they carry the same badge.
    private const array WRITTEN = ['company' => ['linkedin', 'domains'], 'people' => ['linkedin', 'job_title']];

    /** @return list<self> */
    public static function of(string $entityType): array
    {
        return array_values(array_filter(self::cases(), static fn (self $attribute): bool => $attribute->entityType() === $entityType));
    }

    public static function marks(CustomAttribute $attribute): bool
    {
        $entityType = (string) $attribute->entity_type;

        return in_array($attribute->code, self::WRITTEN[$entityType] ?? [], true)
            || ($attribute->isSystemDefined() && in_array($attribute->code, array_map(static fn (self $enriched): string => $enriched->code(), self::of($entityType)), true));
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

    public function label(): string
    {
        return __("enrichment::enrichment.attributes.{$this->code()}");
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
