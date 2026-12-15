<?php

declare(strict_types=1);

namespace App\Enums\CustomAttributes;

use App\Enums\CustomAttributeType;

enum CompanyField: string
{
    use CustomAttributeTrait;

    /**
     * Ideal Customer Profile: Indicates whether the company is the most suitable customer for you
     */
    case ICP = 'icp';

    /**
     * Domains: Website domains of the company (system field)
     */
    case DOMAINS = 'domains';

    /**
     * LinkedIn: The LinkedIn profile URL of the company
     */
    case LINKEDIN = 'linkedin';

    public function getDisplayName(): string
    {
        return match ($this) {
            self::ICP => __('enums/custom-attributes.company.icp.name'),
            self::DOMAINS => __('enums/custom-attributes.company.domains.name'),
            self::LINKEDIN => __('enums/custom-attributes.company.linkedin.name'),
        };
    }

    public function getFieldType(): string
    {
        return match ($this) {
            self::ICP => CustomAttributeType::TOGGLE->value,
            self::DOMAINS => CustomAttributeType::DOMAIN->value,
            self::LINKEDIN => CustomAttributeType::LINK->value,
        };
    }

    public function isSystemDefined(): bool
    {
        return match ($this) {
            self::DOMAINS => true,
            default => false,
        };
    }

    public function getDescription(): string
    {
        return match ($this) {
            self::ICP => 'Indicates whether this company is an Ideal Customer Profile',
            self::DOMAINS => 'Website domains of the company (e.g., example.com)',
            self::LINKEDIN => 'URL to the company\'s LinkedIn profile',
        };
    }

    public function allowsMultipleValues(): bool
    {
        return match ($this) {
            self::DOMAINS => true,
            default => false,
        };
    }

    public function isUniquePerEntityType(): bool
    {
        return match ($this) {
            self::DOMAINS => true,
            default => false,
        };
    }
}
