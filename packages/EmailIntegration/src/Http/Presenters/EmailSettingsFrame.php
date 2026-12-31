<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Http\Presenters;

use App\Enums\WorkspaceCapability;
use App\Models\User;
use App\Models\Workspace;
use App\Support\IconPath;
use App\Web\Records\Presenters\RecordForm;
use App\Web\Settings\Presenters\SettingsMenu;
use Illuminate\Http\Request;

/**
 * What stands around every page of the email settings.
 */
final readonly class EmailSettingsFrame
{
    public const string ACCOUNTS = 'accounts';

    private const array PRIVACY_TABS = ['visibility' => 'lucide-ban', 'record_creation' => 'lucide-user-plus'];

    public function __construct(private SettingsMenu $menu, private RecordForm $form) {}

    /**
     * @return array<string, mixed>
     */
    public function of(Request $request): array
    {
        return [
            'menu' => fn (): array => $this->menu->siblings(),
            'accounts' => ['url' => route('app.workspace.email'), 'label' => __('workspaces.tabs.email'), 'icon' => IconPath::for('lucide-mail')],
        ];
    }

    /**
     * The pages beside the accounts, for a member who manages the email of the workspace.
     *
     * @return list<array{label: string, icon: string, url: string, isActive: bool}>
     */
    public function sections(User $user, Workspace $workspace, string $open): array
    {
        if (! $user->hasWorkspaceCapability($workspace->getKey(), WorkspaceCapability::EmailManage)) {
            return [];
        }

        return [
            ['label' => __('filament/pages/email-accounts.navigation_label'), 'icon' => IconPath::for('lucide-at-sign'), 'url' => route('app.workspace.email'), 'isActive' => $open === self::ACCOUNTS],
            ...array_map(static fn (string $tab, string $icon): array => [
                'label' => __("filament/pages/email-privacy-settings.tabs.{$tab}"),
                'icon' => IconPath::for($icon),
                'url' => route('app.workspace.email.privacy', ['tab' => $tab]),
                'isActive' => $open === $tab,
            ], array_keys(self::PRIVACY_TABS), self::PRIVACY_TABS),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function words(): array
    {
        return [
            'form' => $this->form->interfaceStrings(),
            'ui' => ['delete' => __('filament/pages/email-signatures.actions.delete')],
        ];
    }
}
