<?php

declare(strict_types=1);

namespace Relaticle\ImportWizard\Filament\Pages;

use App\Filament\Resources\OpportunityResource;
use Relaticle\ImportWizard\Enums\ImportEntityType;
use Relaticle\ImportWizard\Http\Controllers\ImportController;

final class ImportOpportunities extends ImportPage
{
    protected static ?string $slug = 'opportunities/import';

    protected static string|array $routeMiddleware = 'react.pages:'.ImportController::class.',show,opportunities';

    public static function getEntityType(): ImportEntityType
    {
        return ImportEntityType::Opportunity;
    }

    public static function getResourceClass(): string
    {
        return OpportunityResource::class;
    }
}
