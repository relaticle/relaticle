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

    /**
     * @param  array<string, mixed>  $fields
     * @return array<string, string|int|null>
     */
    public static function stored(array $fields): array
    {
        $stored = [];
        foreach (self::cases() as $field) {
            $value = $fields[$field->value] ?? null;
            $stored[$field->value] = is_string($value) || is_int($value) ? $value : null;
        }

        return $stored;
    }
}
