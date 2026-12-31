<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Filament\Pages;

use App\Filament\Pages\Concerns\HasWorkspaceSettingsNavigation;
use App\Models\User;
use App\Models\Workspace;
use Filament\Pages\Page;
use Relaticle\EmailIntegration\Filament\Concerns\HasEmailFeatureFlag;
use Relaticle\EmailIntegration\Filament\Concerns\HasEmailSettingsHeader;
use Relaticle\EmailIntegration\Http\Controllers\EmailAccessRequestController;
use Relaticle\EmailIntegration\Models\EmailAccessRequest;

final class EmailAccessRequestsPage extends Page
{
    use HasEmailFeatureFlag;
    use HasEmailSettingsHeader;
    use HasWorkspaceSettingsNavigation;

    protected string $view = 'email-integration::filament.pages.email-access-requests';

    protected static string|array $routeMiddleware = 'react.pages:'.EmailAccessRequestController::class;

    protected static ?string $slug = 'workspace/email/access-requests';

    protected static ?string $navigationLabel = null;

    protected static bool $shouldRegisterNavigation = false;

    protected static string|\BackedEnum|null $navigationIcon = 'lucide-key';

    protected static ?int $navigationSort = 6;

    protected ?string $heading = '';

    public static function sentUrl(Workspace $workspace, ?string $requestId = null): string
    {
        $parameters = $requestId === null
            ? ['tableFilters' => ['direction' => ['value' => 'outgoing']]]
            : ['request' => $requestId];

        return self::getUrl($parameters, panel: 'app', tenant: $workspace);
    }

    public static function getNavigationLabel(): string
    {
        return __('filament/pages/email-access-requests.navigation_label');
    }

    public function getTitle(): string
    {
        return __('filament/pages/email-access-requests.navigation_label');
    }

    public static function getNavigationBadge(): ?string
    {
        /** @var User|null $user */
        $user = auth()->user();

        if ($user === null) {
            return null;
        }

        $count = EmailAccessRequest::countPendingIncomingFor($user, $user->currentWorkspace);

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): string
    {
        return 'primary';
    }
}
