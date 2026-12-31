<?php

declare(strict_types=1);

namespace Relaticle\ImportWizard\Filament\Pages;

use App\Filament\Resources\TaskResource;
use Relaticle\ImportWizard\Enums\ImportEntityType;
use Relaticle\ImportWizard\Http\Controllers\ImportController;

/**
 * Import page for tasks using the new import wizard.
 */
final class ImportTasks extends ImportPage
{
    protected static ?string $slug = 'tasks/import';

    protected static string|array $routeMiddleware = 'react.pages:'.ImportController::class.',show,tasks';

    public static function getEntityType(): ImportEntityType
    {
        return ImportEntityType::Task;
    }

    public static function getResourceClass(): string
    {
        return TaskResource::class;
    }
}
