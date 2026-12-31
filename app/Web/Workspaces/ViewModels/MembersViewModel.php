<?php

declare(strict_types=1);

namespace App\Web\Workspaces\ViewModels;

use App\Attributes\ActiveWorkspace;
use App\Domain\Workspaces\Data\RosterEntry;
use App\Domain\Workspaces\Queries\RosterQuery;
use App\Models\User;
use App\Models\Workspace;
use App\Support\PageLinks;
use App\Support\Words;
use App\Web\Frame\Support\RequestedPage;
use App\Web\Settings\Presenters\ListWords;
use App\Web\Settings\Presenters\SettingsMenu;
use App\Web\Workspaces\Presenters\MembershipQuestions;
use App\Web\Workspaces\Presenters\RoleChoices;
use Filament\Facades\Filament;
use Illuminate\Container\Attributes\CurrentUser;
use Inertia\ProvidesInertiaProperties;
use Inertia\RenderContext;

final readonly class MembersViewModel implements ProvidesInertiaProperties
{
    private const array PAGE_SIZES = [25, 50, 100];

    public function __construct(
        #[CurrentUser] private User $user,
        #[ActiveWorkspace] private Workspace $workspace,
        private SettingsMenu $menu,
        private RosterQuery $roster,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toInertiaProperties(RenderContext $context): array
    {
        $asked = RequestedPage::of($context->request, 'workspace.members', self::PAGE_SIZES);

        return [
            'menu' => fn (): array => $this->menu->of($context->request),
            'canInvite' => $this->user->can('addWorkspaceMember', $this->workspace),
            'asked' => ['search' => $asked->search, 'perPage' => $asked->perPage],
            'sizes' => self::PAGE_SIZES,
            'list' => fn (): array => $this->rows($asked),
            'roles' => fn (): array => RoleChoices::of($this->user, $this->workspace),
            'compare' => RoleChoices::comparison(...),
            'strings' => $this->words(...),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function rows(RequestedPage $asked): array
    {
        $page = $this->roster->paginate($this->workspace, $asked->search, $asked->page, $asked->perPage);

        return ['data' => array_map($this->row(...), $page->items()), ...PageLinks::of($page)];
    }

    /**
     * @return array<string, mixed>
     */
    private function row(RosterEntry $entry): array
    {
        $isInvited = ! $entry->member instanceof User;

        return [
            'id' => $entry->id,
            'name' => $entry->member->name ?? $entry->email,
            'email' => $entry->email,
            'image' => $isInvited ? null : Filament::getUserAvatarUrl($entry->member),
            'subtitle' => $entry->subtitle(),
            'role' => $entry->role,
            'roleLabel' => $entry->roleLabel(),
            'isOwner' => $entry->isOwner,
            'invitation' => match (true) {
                ! $isInvited => null,
                $entry->isExpired() => 'expired',
                default => 'pending',
            },
            'can' => [
                'changeRole' => $this->user->can('changeRoleOf', [$this->workspace, $entry]),
                'remove' => $this->user->can('removeFromRoster', [$this->workspace, $entry]),
                'resend' => $isInvited && $this->user->can('updateWorkspaceMember', $this->workspace),
                'revoke' => $isInvited && $this->user->can('removeWorkspaceMember', $this->workspace),
                'leave' => $this->user->is($entry->member) && ! $entry->isOwner,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function words(): array
    {
        return [
            ...ListWords::all(),
            'title' => __('workspaces.tabs.members'),
            'sections' => ['invite' => Words::of('workspaces.sections.add_workspace_member'), 'members' => Words::of('workspaces.sections.workspace_members')],
            'table' => Words::of('workspaces.table'),
            'role' => __('workspaces.form.role.label'),
            'role_matrix' => Words::of('workspaces.role_matrix'),
            'actions' => Words::of('workspaces.actions'),
            'who' => __('workspaces.modals.update_workspace_role.description'),
            'questions' => ['remove' => MembershipQuestions::remove(), 'leave' => MembershipQuestions::leave()],
        ];
    }
}
