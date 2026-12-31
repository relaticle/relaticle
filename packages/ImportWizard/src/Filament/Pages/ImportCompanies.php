<?php

declare(strict_types=1);

namespace Relaticle\ImportWizard\Filament\Pages;

use App\Filament\Resources\CompanyResource;
use Relaticle\ImportWizard\Enums\ImportEntityType;
use Relaticle\ImportWizard\Http\Controllers\ImportController;

/**
 * Import page for companies using the new import wizard.
 */
final class ImportCompanies extends ImportPage
{
    protected static ?string $slug = 'companies/import';

    protected static string|array $routeMiddleware = 'react.pages:'.ImportController::class.',show,companies';

    public static function getEntityType(): ImportEntityType
    {
        return ImportEntityType::Company;
    }

    public static function getResourceClass(): string
    {
        return CompanyResource::class;
    }
}
