<?php

declare(strict_types=1);

namespace App\Filament\Resources\PeopleResource\Pages;

use App\Enums\CrmEntity;
use App\Enums\CustomAttributes\PeopleField;
use App\Filament\Components\Infolists\RecordChipEntry;
use App\Filament\Components\Infolists\RecordOverview;
use App\Filament\Concerns\HasRecordPageLayout;
use App\Filament\Resources\CompanyResource;
use App\Filament\Resources\PeopleResource;
use App\Models\People;
use Filament\Actions\Action;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Icon;
use Illuminate\Support\Str;
use Relaticle\CustomAttributes\Services\Phone\CountryPhoneService;
use Relaticle\EmailIntegration\Filament\Concerns\ProvidesComposerToAddress;
use Relaticle\Enrichment\Filament\AutofillActions;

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

    /** @return list<?string> */
    protected function phoneRecordLine(): array
    {
        /** @var People $person */
        $person = $this->getRecord();

        return [$this->phoneFact(PeopleField::JOB_TITLE->value), $person->company?->name];
    }

    /** @return list<Action> */
    protected function phoneQuickActions(): array
    {
        $number = Str::before((string) $this->phoneFact(PeopleField::PHONE_NUMBER->value), ',');

        return $number === '' ? [] : [
            Action::make('call')
                ->label(__('filament/record-page.phone.call'))
                ->icon('lucide-phone')
                ->color('gray')
                ->url('tel:'.resolve(CountryPhoneService::class)->dialNumber($number))
                ->extraAttributes(['class' => 'fi-phone-only', 'data-phone-label' => __('filament/record-page.phone.call')]),
        ];
    }

    /** @return array<int, Action> */
    protected function extraQuickActions(): array
    {
        return AutofillActions::record($this->getRecord());
    }
}
