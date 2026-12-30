<?php

declare(strict_types=1);

namespace App\Web\Records\Enums;

use App\Enums\CrmEntity;
use App\Filament\Exports\BaseExporter;
use App\Filament\Exports\CompanyExporter;
use App\Filament\Exports\PeopleExporter;
use App\Web\Records\Presenters\RecordSummary;
use Relaticle\ImportWizard\Filament\Pages\ImportCompanies;
use Relaticle\ImportWizard\Filament\Pages\ImportPage;
use Relaticle\ImportWizard\Filament\Pages\ImportPeople;

/**
 * The record types whose list and page React draws, each named as its address names it.
 */
enum RecordPage: string
{
    case Companies = 'companies';
    case People = 'people';

    public function entity(): CrmEntity
    {
        return match ($this) {
            self::Companies => CrmEntity::Company,
            self::People => CrmEntity::People,
        };
    }

    /** The corners of a record's picture. */
    public function shape(): string
    {
        return match ($this) {
            self::Companies => 'rounded',
            self::People => 'rounded-full',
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
            self::People => [RecordTab::Activity, RecordTab::Tasks, RecordTab::Notes, RecordTab::Emails, RecordTab::Meetings],
        };
    }

    /**
     * The built-in columns the page lists among the details, each with its icon.
     *
     * @return array<string, string>
     */
    public function builtInDetails(): array
    {
        return match ($this) {
            self::Companies => ['accountOwner.name' => 'lucide-circle-user'],
            self::People => ['company.name' => CrmEntity::Company->icon()],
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
            self::People => [
                'company.name',
                'custom_attributes.emails',
                'custom_attributes.phone_number',
                'custom_attributes.job_title',
                RecordSummary::NEXT_TASK,
                RecordSummary::LAST_INTERACTION,
            ],
        };
    }

    /**
     * The columns that stand under the name on a phone.
     *
     * @return list<string>
     */
    public function phoneLine(): array
    {
        return match ($this) {
            self::Companies => ['custom_attributes.domains'],
            self::People => ['custom_attributes.job_title', 'company.name'],
        };
    }

    /** The column that holds the number a phone can call. */
    public function phoneNumber(): ?string
    {
        return match ($this) {
            self::Companies => null,
            self::People => 'custom_attributes.phone_number',
        };
    }

    /**
     * The record types a form on this page links to. The page's own record is linked already.
     *
     * @return list<CrmEntity>
     */
    public function linkedTypes(): array
    {
        return array_values(array_filter(CrmEntity::linkable(), fn (CrmEntity $entity): bool => $entity !== $this->entity()));
    }

    /** Whether the page links tasks and notes that already exist, and takes them off again. */
    public function linksExisting(): bool
    {
        return match ($this) {
            self::Companies => true,
            self::People => false,
        };
    }

    /**
     * @return class-string<BaseExporter>
     */
    public function exporter(): string
    {
        return match ($this) {
            self::Companies => CompanyExporter::class,
            self::People => PeopleExporter::class,
        };
    }

    /**
     * @return class-string<ImportPage>
     */
    public function importPage(): string
    {
        return match ($this) {
            self::Companies => ImportCompanies::class,
            self::People => ImportPeople::class,
        };
    }
}
