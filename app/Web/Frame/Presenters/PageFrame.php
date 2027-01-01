<?php

declare(strict_types=1);

namespace App\Web\Frame\Presenters;

use App\Contracts\Billing;
use App\Enums\CrmEntity;
use App\Enums\PhoneTab;
use App\Features\EmailIntegration;
use App\Models\User;
use App\Models\Workspace;
use App\Support\IconPath;
use App\Support\Words;
use App\Web\Frame\Support\ReactAddresses;
use Illuminate\Http\Request;
use Laravel\Pennant\Feature;
use Relaticle\EmailIntegration\Services\ComposerClient;

/**
 * @phpstan-import-type Link from MenuLink
 */
final readonly class PageFrame
{
    public function __construct(
        private Billing $billing,
        private ComposerClient $composer,
        private MemberSession $session,
        private ReactAddresses $addresses,
        private AccountMenus $menus,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function props(Request $request, User $user, Workspace $workspace): array
    {
        $home = rtrim(route('app.home', $workspace), '/');

        return [
            'workspace' => ['id' => $workspace->getKey(), ...$this->workspace($workspace)],
            'workspaces' => $this->otherWorkspaces($user, $workspace),
            'workspaceMenu' => $this->menus->workspace($user, $workspace),
            ...$this->menus->member($user, $workspace),
            'navigation' => $this->navigation($request, $user, $workspace),
            'tabs' => $this->tabs($request->fullUrl()),
            'url' => "{$home}/frame",
            'settingsUrl' => "{$home}/settings/all",
            'reactPages' => $this->addresses->visitedFrom($workspace),
            'canInvite' => $user->can('manageMembers', $workspace),
            'billing' => $this->billing->sidebarNotice($user, $workspace),
            'upgrade' => $this->billing->upgradeOffer($user, $workspace),
            ...$this->session->props($request, $user, $workspace),
            'hasEmail' => Feature::active(EmailIntegration::class),
            'strings' => $this->words(),
        ];
    }

    /**
     * @return array{name: string, image: ?string}
     */
    private function workspace(Workspace $workspace): array
    {
        return ['name' => $workspace->name, 'image' => $workspace->getFilamentAvatarUrl()];
    }

    /**
     * @return list<array{name: string, image: ?string, url: ?string}>
     */
    private function otherWorkspaces(User $user, Workspace $current): array
    {
        return array_values($user->allWorkspaces()
            ->reject(static fn (Workspace $workspace): bool => $workspace->is($current))
            ->map(fn (Workspace $workspace): array => [...$this->workspace($workspace), 'url' => route('app.home', $workspace)])
            ->all());
    }

    /**
     * @return list<Link>
     */
    private function navigation(Request $request, User $user, Workspace $workspace): array
    {
        $links = [MenuLink::to(PhoneTab::Home->label(), PhoneTab::Home->icon(), route('app.home', $workspace), $request->routeIs('app.home'))];

        foreach ([CrmEntity::People, CrmEntity::Company, CrmEntity::Opportunity, CrmEntity::Task, CrmEntity::Note] as $type) {
            if ($user->can('viewAny', $type->model())) {
                $page = "app.{$type->relationName()}";
                $links[] = MenuLink::to(__("{$type->words()}.navigation_label"), $type->icon(), route("{$page}.index", $workspace), $request->routeIs("{$page}.*"));
            }
        }

        return Feature::active(EmailIntegration::class)
            ? [...$links, MenuLink::to(__('filament/pages/email-inbox.navigation_label'), 'lucide-mail', route('app.email', $workspace), $request->routeIs('app.email'))]
            : $links;
    }

    /**
     * @return list<array{name: string, label: string, icon: string, url: string, isActive: bool}>
     */
    private function tabs(string $url): array
    {
        $current = PhoneTab::forUrl($url);

        return array_map(static fn (PhoneTab $tab): array => [
            'name' => $tab->value,
            'label' => $tab->label(),
            'icon' => IconPath::for($tab->icon()),
            'url' => $tab->url(),
            'isActive' => $tab === $current,
        ], PhoneTab::cases());
    }

    /**
     * @return array<string, mixed>
     */
    private function words(): array
    {
        $session = $this->session->words();

        return [
            ...$session,
            'favorites' => Words::of('favorites'),
            'phone' => Words::of('filament/panel.phone'),
            'inbox' => Words::of('notifications.panel'),
            'search' => Words::of('filament-panels::global-search'),
            'views' => ['back' => __('filament/panel.tables.views.back')],
            'assistant' => config()->string('chat.assistant_name'),
            'ask' => __('Ask :name', ['name' => config()->string('chat.assistant_name')]),
            'ui' => array_map(trans()->string(...), [
                'submit' => 'filament-actions::modal.actions.submit.label',
                'create' => 'filament-actions::create.single.modal.actions.create.label',
                'are_you_sure' => 'filament-actions::modal.confirmation',
                'expand' => 'filament-panels::layout.actions.sidebar.expand.label',
                'collapse' => 'filament-panels::layout.actions.sidebar.collapse.label',
                'navigation' => 'filament-panels::layout.navigation.label',
                'topbar' => 'filament-panels::layout.topbar.label',
                'tabs' => 'filament/panel.bottom_navigation.label',
                'sidebar' => 'filament/panel.sidebar.label',
                'resize' => 'filament/panel.sidebar.resize',
                'actions' => 'filament-actions::group.trigger.label',
                'settings' => 'filament/panel.user_menu.settings',
                'skip_to_content' => 'filament-panels::layout.skip_to_content.label',
                'back_to_app' => 'filament/panel.settings_layout.back_to_app',
                'invite' => 'filament/pages/dashboard.activation.invite_members',
                'find_workspace' => 'filament-panels::layout.tenant_menu.search_field.placeholder',
            ]) + $session['ui'] + $this->menus->memberStrings(),
            'chats' => $this->chatWords(),
            'composer' => $this->composer->words(),
            'guide' => Words::of('filament/pages/dashboard.activation'),
        ];
    }

    /**
     * @return array<string, string>
     */
    private function chatWords(): array
    {
        return array_map(trans()->string(...), [
            'title' => 'Chats',
            'empty' => "No chats yet. Ask about a deal, a person, or what's overdue.",
            'all' => 'All chats',
            'open_all' => 'Open all chats',
            'actions' => 'Chat actions',
            'rename' => 'Rename chat',
            'delete' => 'Delete chat',
            'delete_body' => 'Delete this chat? Messages and any pending actions will be removed.',
            'new' => 'New chat',
            'close_all' => 'Close all chats panel',
            'search' => 'Search chats...',
            'search_label' => 'Search chats',
            'no_matches' => 'No matches.',
            'failed' => 'Could not load your chats. Try again.',
            'panel' => 'Chat side panel',
            'resize' => 'Resize chat panel',
            'close' => 'Close chat panel',
            'history' => 'View history',
            'history_title' => 'Chat history',
            'search_history' => 'Search history...',
            'search_history_label' => 'Search chat history',
            'loading' => 'Loading…',
            'full_page' => 'Open in full page',
            'copy_id' => 'Copy chat ID',
            'copied' => 'Copied!',
            'remove' => 'Delete',
        ]);
    }
}
