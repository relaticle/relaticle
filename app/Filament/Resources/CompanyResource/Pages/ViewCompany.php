<?php

declare(strict_types=1);

namespace App\Filament\Resources\CompanyResource\Pages;

use App\Enums\CustomAttributes\CompanyField;
use App\Filament\Components\Infolists\RecordChipEntry;
use App\Filament\Concerns\HasRecordPageLayout;
use App\Filament\Resources\CompanyResource;
use App\Web\Records\Controllers\RecordPageController;
use App\Web\Records\Enums\RecordPage;
use Filament\Actions\Action;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Icon;
use Relaticle\EmailIntegration\Filament\Concerns\ProvidesComposerToAddress;
use Relaticle\Enrichment\Filament\AutofillActions;

final class ViewCompany extends ViewRecord
{
    use HasRecordPageLayout;
    use ProvidesComposerToAddress;

    protected static string $resource = CompanyResource::class;

    protected static string|array $routeMiddleware = 'react.pages:'.RecordPageController::class.',show,companies';

    public static function highlightNames(): array
    {
        return RecordPage::Companies->highlights();
    }

    public static function nativeDetailEntries(): array
    {
        return [
            RecordChipEntry::make('accountOwner.name')
                ->label(__('filament/resources/company.pages.view.infolist.fields.account_owner.label'))
                ->beforeLabel(Icon::make('lucide-circle-user')),
        ];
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
