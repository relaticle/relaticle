<?php

declare(strict_types=1);

namespace App\Enums\CustomAttributes;

use App\Enums\CustomAttributeType;

/**
 * People custom attribute codes
 */
enum PeopleField: string
{
    use CustomAttributeTrait;

    case EMAILS = 'emails';
    case PHONE_NUMBER = 'phone_number';
    case JOB_TITLE = 'job_title';
    case LINKEDIN = 'linkedin';

    public function getFieldType(): string
    {
        return match ($this) {
            self::EMAILS => CustomAttributeType::EMAIL->value,
            self::PHONE_NUMBER => CustomAttributeType::PHONE->value,
            self::JOB_TITLE => CustomAttributeType::TEXT->value,
            self::LINKEDIN => CustomAttributeType::LINK->value,
        };
    }

    public function getDisplayName(): string
    {
        return match ($this) {
            self::EMAILS => __('enums/custom-attributes.people.emails.name'),
            self::PHONE_NUMBER => __('enums/custom-attributes.people.phone_number.name'),
            self::JOB_TITLE => __('enums/custom-attributes.people.job_title.name'),
            self::LINKEDIN => __('enums/custom-attributes.people.linkedin.name'),
        };
    }

    public function isSystemDefined(): bool
    {
        return match ($this) {
            self::EMAILS => true,
            default => false,
        };
    }

    public function allowsMultipleValues(): bool
    {
        return match ($this) {
            self::EMAILS => true,
            default => false,
        };
    }

    public function isUniquePerEntityType(): bool
    {
        return match ($this) {
            self::EMAILS => true,
            default => false,
        };
    }
}
