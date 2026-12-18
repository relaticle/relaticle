<?php

declare(strict_types=1);

namespace Relaticle\Enrichment\Enums;

enum EnrichmentField: string
{
    case Headline = 'headline';
    case About = 'about';
    case City = 'city';
    case Region = 'region';
    case Country = 'country';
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
                self::Headline, self::About, self::City, self::Region, self::Country, self::Employer, self::EmployerUrl,
                self::EmployerDomain, self::JobStartDate, self::Seniority, self::Connections,
            ],
            EnrichmentKind::CompaniesProfile => [
                self::Description, self::Industry, self::Specialities, self::EmployeeRange, self::EmployeeCount, self::FoundedYear,
                self::CompanyType, self::City, self::Region, self::Country, self::Followers, self::RevenueRange,
            ],
        };
    }

    /**
     * @param  array<string, mixed>  $fields
     * @return array<string, string|int|list<string>|null>
     */
    public static function stored(EnrichmentKind $kind, array $fields): array
    {
        $stored = [];
        foreach (self::of($kind) as $field) {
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
