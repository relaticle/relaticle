<?php

declare(strict_types=1);

namespace App\Web\Records\Enums;

use App\Domain\Records\Data\TableColumn;
use App\Domain\Records\Enums\CellKind;
use App\Enums\CrmEntity;
use App\Filament\Exports\BaseExporter;
use App\Filament\Exports\CompanyExporter;
use App\Filament\Exports\NoteExporter;
use App\Filament\Exports\OpportunityExporter;
use App\Filament\Exports\PeopleExporter;
use App\Filament\Exports\TaskExporter;
use App\Web\Records\Presenters\RecordSummary;

/**
 * The record types whose list and page React draws, each named as its address names it.
 */
enum RecordPage: string
{
    case Companies = 'companies';
    case People = 'people';
    case Opportunities = 'opportunities';
    case Tasks = 'tasks';
    case Notes = 'notes';

    public function entity(): CrmEntity
    {
        return match ($this) {
            self::Companies => CrmEntity::Company,
            self::People => CrmEntity::People,
            self::Opportunities => CrmEntity::Opportunity,
            self::Tasks => CrmEntity::Task,
            self::Notes => CrmEntity::Note,
        };
    }

    /** The corners of a record's picture, or null when the record shows none beside its name. */
    public function shape(): ?string
    {
        return match ($this) {
            self::Companies => 'rounded',
            self::People, self::Opportunities => 'rounded-full',
            self::Tasks, self::Notes => null,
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
            self::People, self::Opportunities => [RecordTab::Activity, RecordTab::Tasks, RecordTab::Notes, RecordTab::Emails, RecordTab::Meetings],
            self::Tasks, self::Notes => [],
        };
    }

    /** Whether its records also stand on a board. */
    public function hasBoard(): bool
    {
        return match ($this) {
            self::Opportunities, self::Tasks => true,
            self::Companies, self::People, self::Notes => false,
        };
    }

    /** Whether a row opens the form of its record. Every other record has a page of its own. */
    public function opensInForm(): bool
    {
        return match ($this) {
            self::Companies, self::People, self::Opportunities => false,
            self::Tasks, self::Notes => true,
        };
    }

    /**
     * What the page lists among the details besides the custom attributes.
     *
     * @return list<TableColumn>
     */
    public function builtInDetails(): array
    {
        $line = fn (string $name, string $label, string $icon, CellKind $kind): TableColumn => new TableColumn($name, __("{$this->entity()->words()}.{$label}.label"), $icon, $kind);

        return match ($this) {
            self::Companies => [$line('accountOwner.name', 'fields.account_owner', 'lucide-circle-user', CellKind::Member)],
            self::People => [$line('company.name', 'fields.company', CrmEntity::Company->icon(), CellKind::Records)],
            self::Opportunities => [
                $line('company.name', 'pages.view.infolist.fields.company', CrmEntity::Company->icon(), CellKind::Records),
                $line('contact.name', 'pages.view.infolist.fields.contact', CrmEntity::People->icon(), CellKind::Records),
            ],
            self::Tasks, self::Notes => [],
        };
    }

    /**
     * The column behind each built-in detail a member may edit in place.
     *
     * @return array<string, string>
     */
    public function editableColumns(): array
    {
        return match ($this) {
            self::Companies => ['accountOwner.name' => 'account_owner_id'],
            self::People => ['company.name' => 'company_id'],
            self::Opportunities => ['company.name' => 'company_id', 'contact.name' => 'contact_id'],
            self::Tasks, self::Notes => [],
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
            self::Opportunities => [
                RecordSummary::STAGE_PROGRESS,
                'custom_attributes.amount',
                'custom_attributes.close_date',
                'company.name',
                'contact.name',
                RecordSummary::NEXT_TASK,
            ],
            self::Tasks, self::Notes => [],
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
            self::Opportunities => ['custom_attributes.stage', 'custom_attributes.amount'],
            self::Tasks, self::Notes => [],
        };
    }

    /** The column that holds the number a phone can call. */
    public function phoneNumber(): ?string
    {
        return match ($this) {
            self::People => 'custom_attributes.phone_number',
            self::Companies, self::Opportunities, self::Tasks, self::Notes => null,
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
            self::Companies, self::Opportunities => true,
            self::People, self::Tasks, self::Notes => false,
        };
    }

    /** Whether the page takes several linked records off at once. */
    public function detachesSelected(CrmEntity $linked): bool
    {
        return $this->linksExisting() && ($linked === CrmEntity::Note || $this === self::Opportunities);
    }

    /** Whether one email can go to every ticked record. */
    public function takesMassSend(): bool
    {
        return match ($this) {
            self::Companies, self::People => true,
            self::Opportunities, self::Tasks, self::Notes => false,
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
            self::Opportunities => OpportunityExporter::class,
            self::Tasks => TaskExporter::class,
            self::Notes => NoteExporter::class,
        };
    }
}
