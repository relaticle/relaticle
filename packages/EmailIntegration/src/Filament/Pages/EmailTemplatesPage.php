<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Filament\Pages;

use App\Filament\Pages\Concerns\HasWorkspaceSettingsNavigation;
use Filament\Pages\Page;
use Relaticle\EmailIntegration\Filament\Concerns\HasEmailFeatureFlag;

final class EmailTemplatesPage extends Page
{
    use HasEmailFeatureFlag;
    use HasWorkspaceSettingsNavigation;

    protected string $view = 'email-integration::filament.pages.email-templates';

    protected static ?string $slug = 'workspace/email/templates';

    protected static bool $shouldRegisterNavigation = false;

    protected static string|\BackedEnum|null $navigationIcon = 'lucide-file-text';

    public function getTitle(): string
    {
        return __('workspaces.tabs.email');
    }

    public static function getNavigationLabel(): string
    {
        return __('filament/pages/email-inbox.tabs.templates');
    }
}
