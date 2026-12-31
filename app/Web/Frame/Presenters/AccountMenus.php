<?php

declare(strict_types=1);

namespace App\Web\Frame\Presenters;

use App\Enums\SupportFormType;
use App\Features\SupportMenu;
use App\Models\User;
use App\Models\Workspace;
use App\Support\IconPath;
use App\Support\SupportForms;
use App\Web\Settings\Enums\SettingsPage;
use Laravel\Pennant\Feature;

/**
 * The menu behind the member's picture and the one behind the workspace's name.
 *
 * @phpstan-type MenuRow array{name: string, label: string, icon: string, url: string, isNewTab: bool, isPost: bool}
 */
final readonly class AccountMenus
{
    public function __construct(private SupportForms $support) {}

    /**
     * @return array{user: array{id: string, name: string, image: string}, userMenu: list<list<MenuRow>>}
     */
    public function member(User $user, ?Workspace $workspace): array
    {
        return [
            'user' => ['id' => $user->getKey(), 'name' => $user->name, 'image' => $user->avatar],
            'userMenu' => array_values(array_filter([
                $this->settings($user, $workspace),
                $this->support($user, $workspace),
                [$this->row('logout', __('filament-panels::layout.actions.logout.label'), 'lucide-log-out', route('app.logout'), isPost: true)],
            ])),
        ];
    }

    /**
     * @return array{before: list<MenuRow>, after: list<MenuRow>}
     */
    public function workspace(User $user, Workspace $workspace): array
    {
        $before = [];
        $billing = SettingsPage::Billing->urlFor($user, $workspace);

        foreach (SettingsPage::ofWorkspace() as $page) {
            $url = $page === SettingsPage::Billing ? null : $page->urlFor($user, $workspace);

            if ($url !== null) {
                $before[] = $this->row('profile', __('workspaces.edit_workspace'), 'lucide-settings', $url);

                break;
            }
        }

        if ($billing !== null) {
            $before[] = $this->row('billing', __('billing.title'), SettingsPage::Billing->icon(), $billing);
        }

        return ['before' => $before, 'after' => [$this->row('register', __('filament/pages/workspaces.create_workspace.label'), 'lucide-plus', route('app.new'))]];
    }

    /**
     * @return array<string, string>
     */
    public function memberStrings(): array
    {
        return array_map(trans()->string(...), [
            'user_menu' => 'filament-panels::layout.actions.open_user_menu.label',
            'theme' => 'filament-panels::layout.actions.theme_switcher.label',
            'light' => 'filament-panels::layout.actions.theme_switcher.light.label',
            'dark' => 'filament-panels::layout.actions.theme_switcher.dark.label',
            'system' => 'filament-panels::layout.actions.theme_switcher.system.label',
        ]);
    }

    /**
     * @return list<MenuRow>
     */
    private function settings(User $user, ?Workspace $workspace): array
    {
        if (! $workspace instanceof Workspace || ! $user->hasVerifiedEmail()) {
            return [];
        }

        $rows = [$this->row('settings', __('filament/panel.user_menu.settings'), 'lucide-settings', route(SettingsPage::Profile->value, $workspace))];
        $tokens = SettingsPage::AccessTokens->urlFor($user, $workspace);

        return $tokens === null ? $rows : [...$rows, $this->row('api_tokens', __('access-tokens.user_menu'), 'lucide-key', $tokens)];
    }

    /**
     * The support forms that have an address, each filled in with who asks and from where.
     *
     * @return list<MenuRow>
     */
    private function support(User $user, ?Workspace $workspace): array
    {
        if (! Feature::active(SupportMenu::class)) {
            return [];
        }

        $rows = [];

        foreach (SupportFormType::cases() as $form) {
            $url = $this->support->publicUrl($form, [
                'user_email' => $user->email,
                'user_name' => $user->name,
                'workspace_id' => (string) $workspace?->getKey(),
                'source_url' => url()->current(),
                'app_version' => (string) config('app.version', ''),
            ]);

            if ($url !== null) {
                $rows[] = $this->row("support_{$form->value}", $form->label(), $form->icon(), $url, isNewTab: true);
            }
        }

        return $rows;
    }

    /**
     * @return MenuRow
     */
    private function row(string $name, string $label, string $icon, string $url, bool $isNewTab = false, bool $isPost = false): array
    {
        return ['name' => $name, 'label' => $label, 'icon' => IconPath::for($icon), 'url' => $url, 'isNewTab' => $isNewTab, 'isPost' => $isPost];
    }
}
