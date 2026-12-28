<?php

declare(strict_types=1);

namespace App\Filament\Resources\CompanyResource\Pages;

use App\Enums\CustomAttributes\CompanyField;
use App\Filament\Components\Infolists\RecordChipEntry;
use App\Filament\Components\Infolists\RecordOverview;
use App\Filament\Concerns\HasRecordPageLayout;
use App\Filament\Resources\CompanyResource;
use App\Services\Companies\CompanyRecordProps;
use Filament\Actions\Action;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Icon;
use Livewire\Attributes\Locked;
use Override;
use Relaticle\EmailIntegration\Filament\Concerns\ProvidesComposerToAddress;
use Relaticle\Enrichment\Filament\AutofillActions;

final class ViewCompany extends ViewRecord
{
    use HasRecordPageLayout;
    use ProvidesComposerToAddress;

    protected static string $resource = CompanyResource::class;

    protected static string|array $routeMiddleware = 'react.companies:show';

    // React then draws the page, and this class only the forms, the questions and the open tab.
    #[Locked]
    public bool $isBesideReact = false;

    public static function highlightNames(): array
    {
        return [
            'accountOwner.name',
            'custom_attributes.domains',
            'custom_attributes.icp',
            RecordOverview::NEXT_TASK,
            RecordOverview::LAST_INTERACTION,
            'custom_attributes.linkedin',
        ];
    }

    public static function nativeDetailEntries(): array
    {
        return [
            RecordChipEntry::make('accountOwner.name')
                ->label(__('filament/resources/company.pages.view.infolist.fields.account_owner.label'))
                ->beforeLabel(Icon::make('lucide-circle-user')),
        ];
    }

    #[Override]
    public function mount(int|string $record): void
    {
        parent::mount($record);

        $manager = CompanyResource::getRelations()[$this->activeRelationManager ?? ''] ?? null;

        if ($this->isBesideReact && is_string($manager) && isset(CompanyRecordProps::TABLES[$manager])) {
            $this->activeRelationManager = null;
        }
    }

    #[Override]
    public function getView(): string
    {
        return $this->isBesideReact ? 'filament.app.company-record-dialogs' : parent::getView();
    }

    /** @return list<?string> */
    protected function phoneRecordLine(): array
    {
        return [$this->phoneFact(CompanyField::DOMAINS->value)];
    }

    /** @return array<int, Action> */
    protected function extraQuickActions(): array
    {
        return AutofillActions::record($this->getRecord());
    }
}
