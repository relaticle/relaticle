<?php

declare(strict_types=1);

namespace App\Web\Records\Enums;

use App\Enums\CrmEntity;
use App\Filament\Exports\BaseExporter;
use App\Filament\Exports\CompanyExporter;
use App\Web\Records\Presenters\RecordSummary;

/**
 * The record types whose list and page React draws, each named as its address names it.
 */
enum RecordPage: string
{
    case Companies = 'companies';

    public function entity(): CrmEntity
    {
        return match ($this) {
            self::Companies => CrmEntity::Company,
        };
    }

    /** The language file of the record type. */
    public function words(): string
    {
        return match ($this) {
            self::Companies => 'filament/resources/company',
        };
    }

    /** The corners of a record's picture. */
    public function shape(): string
    {
        return match ($this) {
            self::Companies => 'rounded',
        };
    }

    /**
     * What a row and a page read besides the record itself.
     *
     * @return list<string>
     */
    public function relations(): array
    {
        return match ($this) {
            self::Companies => ['accountOwner', 'media', 'domainValue', 'customAttributeValues.customAttribute.options'],
        };
    }

    /**
     * The tabs in order. The page's address names a tab by its place in this list.
     *
     * @return list<RecordTab>
     */
    public function tabs(): array
    {
        return match ($this) {
            self::Companies => [RecordTab::Activity, RecordTab::People, RecordTab::Tasks, RecordTab::Notes, RecordTab::Emails, RecordTab::Meetings],
        };
    }

    /**
     * The built-in columns the page lists among the details.
     *
     * @return list<string>
     */
    public function builtInDetails(): array
    {
        return match ($this) {
            self::Companies => ['accountOwner.name'],
        };
    }

    /**
     * @return list<string>
     */
    public function highlights(): array
    {
        return match ($this) {
            self::Companies => [
                'accountOwner.name',
                'custom_attributes.domains',
                'custom_attributes.icp',
                RecordSummary::NEXT_TASK,
                RecordSummary::LAST_INTERACTION,
                'custom_attributes.linkedin',
            ],
        };
    }

    /**
     * @return class-string<BaseExporter>
     */
    public function exporter(): string
    {
        return match ($this) {
            self::Companies => CompanyExporter::class,
        };
    }
}
