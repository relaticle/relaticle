<?php

declare(strict_types=1);

namespace App\Filament\Resources\PeopleResource\Pages;

use App\Enums\CrmEntity;
use App\Filament\Components\Infolists\RecordChipEntry;
use App\Filament\Components\Infolists\RecordOverview;
use App\Filament\Concerns\HasRecordPageLayout;
use App\Filament\Resources\CompanyResource;
use App\Filament\Resources\PeopleResource;
use App\Models\People;
use Filament\Actions\Action;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Icon;
use Relaticle\EmailIntegration\Filament\Concerns\ProvidesComposerToAddress;
use Relaticle\Enrichment\EnrichmentGate;
use Relaticle\Enrichment\Filament\AutofillActions;
use Relaticle\Enrichment\Filament\EnrichAction;
use Relaticle\Enrichment\Models\Enrichment;

final class ViewPeople extends ViewRecord
{
    use HasRecordPageLayout;
    use ProvidesComposerToAddress;

    protected static string $resource = PeopleResource::class;

    public static function highlightNames(): array
    {
        return [
            'company.name',
            'custom_attributes.emails',
            'custom_attributes.phone_number',
            'custom_attributes.job_title',
            RecordOverview::NEXT_TASK,
            RecordOverview::LAST_INTERACTION,
        ];
    }

    public static function nativeDetailEntries(): array
    {
        return [
            RecordChipEntry::make('company.name')
                ->label(__('filament/resources/person.pages.view.infolist.fields.company.label'))
                ->beforeLabel(Icon::make(CrmEntity::Company->icon()))
                ->color('primary')
                ->url(fn (People $record): ?string => $record->company ? CompanyResource::getUrl('view', [$record->company]) : null),
        ];
    }

    /** @return array<int, Action> */
    protected function extraQuickActions(): array
    {
        return [
            ...(EnrichmentGate::configured() ? [EnrichAction::make()] : []),
            ...AutofillActions::record($this->getRecord()),
            ...(Enrichment::query()->forRecord($this->getRecord())->removable()->exists() ? [EnrichAction::remove()] : []),
        ];
    }
}
