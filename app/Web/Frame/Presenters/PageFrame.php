<?php

declare(strict_types=1);

namespace App\Web\Frame\Presenters;

use App\Contracts\Billing;
use App\Enums\PhoneTab;
use App\Enums\WorkspaceCapability;
use App\Features\EmailIntegration;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CanonicalRecordUrl;
use App\Support\IconPath;
use App\Support\Impersonation\Impersonator;
use App\Support\PlainText;
use App\Support\Words;
use App\Web\Chats\Presenters\SidebarChats;
use App\Web\Onboarding\Presenters\SidebarGuide;
use App\Web\Workspaces\Presenters\InvitationCard;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Navigation\NavigationGroup;
use Filament\Navigation\NavigationItem;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Laravel\Pennant\Feature;
use Relaticle\Chat\Services\ChatContextService;
use Relaticle\EmailIntegration\Services\ComposerClient;

/**
 * The menus come from the panel while Livewire pages still draw them too, so both frames list the same pages.
 *
 * @phpstan-type MenuRow array{name: string, label: string, icon: string, url: string, isNewTab: bool, isPost: bool}
 */
final readonly class PageFrame
{
    public function __construct(
        private Billing $billing,
        private SidebarFavorites $favorites,
        private SidebarChats $chats,
        private ChatContextService $chatContext,
        private ComposerClient $composer,
        private SidebarGuide $guide,
        private InvitationCard $invitation,
        private Impersonator $impersonator,
        private CanonicalRecordUrl $urls,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function props(Request $request, User $user, Workspace $workspace): array
    {
        return [
            'frame' => fn (): array => [
                'workspace' => $this->workspace($workspace),
                'workspaces' => $this->otherWorkspaces($user, $workspace),
                'workspaceMenu' => $this->workspaceMenu(),
                'user' => ['id' => $user->getKey(), 'name' => $user->name, 'image' => Filament::getUserAvatarUrl($user)],
                'userMenu' => $this->userMenu(),
                'navigation' => $this->navigation(),
                'tabs' => $this->tabs($request->fullUrl()),
                'url' => rtrim((string) Filament::getUrl($workspace), '/').'/frame',
                'reactUrls' => $this->urls->reactListUrls($workspace),
                'canInvite' => $user->can('manageMembers', $workspace),
                'billing' => $this->billing->sidebarNotice($user, $workspace),
                'upgrade' => $this->billing->upgradeOffer($user, $workspace),
                'deletion' => $this->deletion($user, $workspace),
                'impersonated' => $this->impersonator->active($request) ? ['text' => __('filament/panel.impersonation.banner', ['name' => $user->name, 'email' => $user->email]), 'stopUrl' => route('impersonation.stop')] : null,
                'timezoneUrl' => $user->timezone === null ? route('filament.app.timezone.sync') : null,
                'hasEmail' => Feature::active(EmailIntegration::class),
                'strings' => $this->words(),
            ],
            'favorites' => fn (): array => $this->favorites->tree($user, $workspace),
            'chats' => fn (): array => $this->chats->recent($user),
            'guide' => fn (): ?array => $this->guide->for($user, $workspace),
            'invitation' => fn (): ?array => $this->invitation->for($user),
            'chatRecord' => fn (): array => $this->chatRecord($request->fullUrl()),
        ];
    }

    /**
     * The record the assistant takes as "this".
     *
     * @return array{type: ?string, id: ?string, label: ?string}
     */
    private function chatRecord(string $url): array
    {
        ['record_type' => $type, 'record_id' => $id, 'record_name' => $label] = $this->chatContext->getContextForUrl($url);

        return ['type' => $type, 'id' => $id, 'label' => $label];
    }

    /**
     * @return array{text: string, canCancel: bool}|null
     */
    private function deletion(User $user, Workspace $workspace): ?array
    {
        return $workspace->isScheduledForDeletion() ? [
            'text' => __('workspaces.deletion_banner.message', ['date' => $workspace->scheduled_deletion_at?->isoFormat('LL')]),
            'canCancel' => $user->hasWorkspaceCapability($workspace->getKey(), WorkspaceCapability::WorkspaceManage),
        ] : null;
    }

    /**
     * @return array{name: string, image: ?string}
     */
    private function workspace(Workspace $workspace): array
    {
        return ['name' => $workspace->name, 'image' => Filament::getTenantAvatarUrl($workspace)];
    }

    /**
     * @return list<array{name: string, image: ?string, url: ?string}>
     */
    private function otherWorkspaces(User $user, Workspace $current): array
    {
        return array_values(collect(Filament::getUserTenants($user))
            ->whereInstanceOf(Workspace::class)
            ->reject(static fn (Workspace $workspace): bool => $workspace->is($current))
            ->map(fn (Workspace $workspace): array => [...$this->workspace($workspace), 'url' => Filament::getUrl($workspace)])
            ->all());
    }

    /**
     * @return array{before: list<MenuRow>, after: list<MenuRow>}
     */
    private function workspaceMenu(): array
    {
        [$before, $after] = $this->visible(Filament::getCurrentOrDefaultPanel()->getTenantMenuItemGroups())
            ->partition(static fn (Action $action): bool => $action->getSort() < 0);

        return ['before' => $this->rows($before), 'after' => $this->rows($after)];
    }

    /**
     * @return list<list<MenuRow>>
     */
    private function userMenu(): array
    {
        return array_values(collect(Filament::getCurrentOrDefaultPanel()->getUserMenuItemGroups())
            ->map(fn (array $group): array => $this->rows($this->visible([$group])))
            ->reject(static fn (array $rows): bool => $rows === [])
            ->all());
    }

    /**
     * @param  array<int, array<string|int, Action>>  $groups
     * @return Collection<int, Action>
     */
    private function visible(array $groups): Collection
    {
        return collect($groups)
            ->collapse()
            ->filter(static fn (Action $action): bool => $action->isVisible() && filled($action->getUrl()) && $action->getName() !== 'phone_settings')
            ->sortBy(static fn (Action $action): int => $action->getSort())
            ->values();
    }

    /**
     * @param  Collection<int, Action>  $actions
     * @return list<MenuRow>
     */
    private function rows(Collection $actions): array
    {
        return array_values($actions->map(static fn (Action $action): array => [
            'name' => (string) $action->getName(),
            'label' => PlainText::of($action->getLabel()),
            'icon' => IconPath::for(self::iconName($action->getIcon())),
            'url' => (string) $action->getUrl(),
            'isNewTab' => $action->shouldOpenUrlInNewTab(),
            'isPost' => $action->shouldPostToUrl(),
        ])->all());
    }

    /**
     * @return list<array{label: ?string, items: list<array{label: string, icon: string, url: string, isActive: bool}>}>
     */
    private function navigation(): array
    {
        return array_values(array_map(static fn (NavigationGroup $group): array => [
            'label' => $group->getLabel() === null ? null : PlainText::of($group->getLabel()),
            'items' => array_values(collect($group->getItems())->map(static fn (NavigationItem $item): array => [
                'label' => PlainText::of($item->getLabel()),
                'icon' => IconPath::for(self::iconName($item->getIcon())),
                'url' => (string) $item->getUrl(),
                'isActive' => $item->isActive(),
            ])->all()),
        ], Filament::getNavigation()));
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
        return [
            'favorites' => Words::of('favorites'),
            'phone' => Words::of('filament/panel.phone'),
            'inbox' => Words::of('notifications.panel'),
            'search' => Words::of('filament-panels::global-search'),
            'views' => ['back' => __('filament/panel.tables.views.back')],
            'assistant' => config()->string('chat.assistant_name'),
            'ask' => __('Ask :name', ['name' => config()->string('chat.assistant_name')]),
            'ui' => array_map(trans()->string(...), [
                'close' => 'Close',
                'cancel' => 'filament-actions::modal.actions.cancel.label',
                'submit' => 'filament-actions::modal.actions.submit.label',
                'confirm' => 'filament-actions::modal.actions.confirm.label',
                'create' => 'filament-actions::create.single.modal.actions.create.label',
                'are_you_sure' => 'filament-actions::modal.confirmation',
                'expand' => 'filament-panels::layout.actions.sidebar.expand.label',
                'collapse' => 'filament-panels::layout.actions.sidebar.collapse.label',
                'navigation' => 'filament-panels::layout.navigation.label',
                'topbar' => 'filament-panels::layout.topbar.label',
                'tabs' => 'filament/panel.bottom_navigation.label',
                'resize' => 'filament/panel.sidebar.resize',
                'user_menu' => 'filament-panels::layout.actions.open_user_menu.label',
                'invite' => 'filament/pages/dashboard.activation.invite_members',
                'find_workspace' => 'filament-panels::layout.tenant_menu.search_field.placeholder',
                'theme' => 'filament-panels::layout.actions.theme_switcher.label',
                'light' => 'filament-panels::layout.actions.theme_switcher.light.label',
                'dark' => 'filament-panels::layout.actions.theme_switcher.dark.label',
                'system' => 'filament-panels::layout.actions.theme_switcher.system.label',
            ]),
            'chats' => $this->chatWords(),
            'composer' => $this->composer->words(),
            'guide' => Words::of('filament/pages/dashboard.activation'),
            'invitation' => ['joining_as' => __('workspaces.invitation.joining_as'), 'decline' => __('workspaces.pending_for_user.decline')],
            'deletion' => ['cancel' => __('workspaces.actions.cancel_deletion'), ...Words::of('workspaces.modals.cancel_deletion')],
            'impersonation' => Words::of('filament/panel.impersonation'),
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

    private static function iconName(mixed $icon): string
    {
        return is_string($icon) ? $icon : 'lucide-circle';
    }
}
