<?php

declare(strict_types=1);

namespace Relaticle\Enrichment\Enums;

use App\Enums\CustomAttributeType;

enum EnrichmentField: string
{
    case Headline = 'headline';
    case About = 'about';
    case City = 'city';
    case Region = 'region';
    case Country = 'country';
    case Location = 'location';
    case Employer = 'employer';
    case EmployerUrl = 'employer_url';
    case EmployerDomain = 'employer_domain';
    case JobStartDate = 'job_start_date';
    case Seniority = 'seniority';
    case Connections = 'connections';
    case Description = 'description';
    case Industry = 'industry';
    case Specialities = 'specialities';
    case EmployeeRange = 'employee_range';
    case EmployeeCount = 'employee_count';
    case FoundedYear = 'founded_year';
    case CompanyType = 'company_type';
    case Followers = 'followers';
    case RevenueRange = 'revenue_range';

    /** @return list<self> */
    public static function of(EnrichmentKind $kind): array
    {
        return match ($kind) {
            EnrichmentKind::PeopleLinkedIn => [
                self::Headline, self::About, self::City, self::Region, self::Country, self::Location, self::Employer, self::EmployerUrl,
                self::EmployerDomain, self::JobStartDate, self::Seniority, self::Connections,
            ],
            EnrichmentKind::CompaniesProfile => [
                self::Description, self::Industry, self::Specialities, self::EmployeeRange, self::EmployeeCount, self::FoundedYear,
                self::CompanyType, self::City, self::Region, self::Country, self::Location, self::Followers, self::RevenueRange,
            ],
            EnrichmentKind::AttributesAutofill => [],
        };
    }

    /** @return list<self> */
    public static function defaults(EnrichmentKind $kind): array
    {
        return match ($kind) {
            EnrichmentKind::PeopleLinkedIn => [self::Location],
            EnrichmentKind::CompaniesProfile => [self::Description, self::Industry, self::Location, self::EmployeeRange, self::FoundedYear],
            EnrichmentKind::AttributesAutofill => [],
        };
    }

    /** @param array<array-key, mixed> $profile */
    public function read(array $profile): mixed
    {
        if ($this !== self::Location) {
            return $profile[$this->value] ?? null;
        }

        $parts = array_filter(
            array_map(static fn (self $part): mixed => $profile[$part->value] ?? null, [self::City, self::Region, self::Country]),
            static fn (mixed $part): bool => is_string($part) && trim($part) !== '',
        );

        return $parts === [] ? null : implode(', ', array_map(trim(...), $parts));
    }

    public function label(?string $locale = null): string
    {
        return __("enrichment::enrichment.fields.{$this->value}", [], $locale);
    }

    /** @return list<CustomAttributeType> */
    public function attributeTypes(): array
    {
        // An attribute added from the Enrichment page takes the first type.
        return match ($this) {
            self::EmployeeRange => [CustomAttributeType::SELECT],
            self::Specialities => [CustomAttributeType::TAGS_INPUT],
            self::EmployeeCount, self::FoundedYear, self::Followers, self::Connections => [CustomAttributeType::NUMBER],
            self::JobStartDate => [CustomAttributeType::DATE],
            self::EmployerUrl => [CustomAttributeType::LINK],
            self::About, self::Description => [CustomAttributeType::TEXTAREA, CustomAttributeType::TEXT],
            self::Headline, self::City, self::Region, self::Country, self::Location, self::Employer, self::EmployerDomain, self::Seniority,
            self::Industry, self::CompanyType, self::RevenueRange => [CustomAttributeType::TEXT],
        };
    }

    /** @return list<string> */
    public function options(): array
    {
        return $this === self::EmployeeRange ? array_column(EmployeeRange::cases(), 'value') : [];
    }

    /**
     * @param  array<string, mixed>  $fields
     * @return array<string, string|int|list<string>|null>
     */
    public static function stored(EnrichmentKind $kind, array $fields): array
    {
        $stored = [];
        foreach (self::of($kind) as $field) {
            // read() joins it from the stored parts, so a profile kept before it existed still fills it.
            if ($field === self::Location) {
                continue;
            }

            $value = $fields[$field->value] ?? null;
            $stored[$field->value] = match (true) {
                is_string($value), is_int($value) => $value,
                is_array($value) && array_is_list($value) => array_values(array_filter($value, is_string(...))),
                default => null,
            };
        }

        return $stored;
    }
}
