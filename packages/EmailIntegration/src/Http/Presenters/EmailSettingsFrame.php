<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Http\Presenters;

use App\Support\IconPath;
use App\Web\Records\Presenters\RecordForm;
use App\Web\Settings\Presenters\SettingsMenu;
use Illuminate\Http\Request;
use Relaticle\EmailIntegration\Filament\Pages\EmailAccountsPage;
use Relaticle\EmailIntegration\Filament\Pages\EmailPrivacySettingsPage;

/**
 * What stands around every page of the email settings.
 */
final readonly class EmailSettingsFrame
{
    public const string ACCOUNTS = 'accounts';

    public function __construct(private SettingsMenu $menu, private RecordForm $form) {}

    /**
     * @return array<string, mixed>
     */
    public function of(Request $request): array
    {
        return [
            'menu' => fn (): array => $this->menu->of($request),
            'accounts' => ['url' => EmailAccountsPage::getUrl(), 'label' => __('workspaces.tabs.email'), 'icon' => IconPath::for('lucide-mail')],
        ];
    }

    /**
     * The pages beside the accounts, for a member who manages the email of the workspace.
     *
     * @return list<array{label: string, icon: string, url: string, isActive: bool}>
     */
    public function sections(string $open): array
    {
        if (! EmailPrivacySettingsPage::canAccess()) {
            return [];
        }

        return [
            ['label' => EmailAccountsPage::getNavigationLabel(), 'icon' => IconPath::for('lucide-at-sign'), 'url' => EmailAccountsPage::getUrl(), 'isActive' => $open === self::ACCOUNTS],
            ...array_map(static fn (string $tab, string $icon): array => [
                'label' => __("filament/pages/email-privacy-settings.tabs.{$tab}"),
                'icon' => IconPath::for($icon),
                'url' => EmailPrivacySettingsPage::getUrl(['tab' => $tab]),
                'isActive' => $open === $tab,
            ], array_keys(EmailPrivacySettingsPage::TABS), EmailPrivacySettingsPage::TABS),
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
