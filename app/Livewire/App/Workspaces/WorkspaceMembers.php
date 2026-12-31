<?php

declare(strict_types=1);

namespace App\Livewire\App\Workspaces;

use App\Actions\Jetstream\RemoveWorkspaceMember;
use App\Actions\Jetstream\UpdateWorkspaceMemberRole;
use App\Domain\Workspaces\Actions\ResendWorkspaceInvitation;
use App\Domain\Workspaces\Actions\RevokeWorkspaceInvitation;
use App\Domain\Workspaces\Data\RosterEntry;
use App\Domain\Workspaces\Queries\RosterQuery;
use App\Enums\WorkspaceRole;
use App\Features\EmailIntegration;
use App\Filament\Actions\LeaveWorkspaceAction;
use App\Livewire\BaseLivewireComponent;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceInvitation;
use App\Support\Workspaces\RoleOptions;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Facades\Filament;
use Filament\Forms\Components\Radio;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Laravel\Pennant\Feature;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;

/**
 * One roster of everyone with access, joined or not: a pending invitation is a
 * row awaiting acceptance rather than a second list that appears and pushes the
 * page around. Rows are arrays, not models, because the two halves come from
 * different tables and neither can honestly stand in for the other.
 *
 * A row carries its RosterEntry beside the plain values the columns read.
 *
 * No per-invitation copy-link action: issueToken() stores only a hash, so
 * copying could only re-mint and invalidate the link already in the inbox.
 */
final class WorkspaceMembers extends BaseLivewireComponent implements Tables\Contracts\HasTable
{
    use Tables\Concerns\InteractsWithTable;

    // The roster query scopes on $this->workspace->id alone and Membership carries no
    // global scope, so this property is what keeps it inside one workspace.
    #[Locked]
    public Workspace $workspace;

    public function mount(Workspace $workspace): void
    {
        $this->workspace = $workspace;
    }

    #[On('workspaceInvitationSent')]
    public function refreshRoster(): void
    {
        $this->resetTable();
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(fn (?string $search, int|string $page, int|string $recordsPerPage): LengthAwarePaginator => $this->roster($search, $page, $recordsPerPage))
            ->searchable()
            ->searchPlaceholder(__('workspaces.table.search_placeholder'))
            // The roster always holds the owner, so the only way to empty it is
            // a search that matches nobody.
            ->emptyStateIcon('lucide-search')
            ->emptyStateHeading(__('workspaces.table.no_results.heading'))
            ->emptyStateDescription(__('workspaces.table.no_results.description'))
            ->columns([
                Tables\Columns\ViewColumn::make('identity')
                    ->label(__('workspaces.table.user'))
                    ->view('filament.tables.columns.roster-identity'),
                Tables\Columns\TextColumn::make('role')
                    ->label(__('workspaces.table.role'))
                    ->badge()
                    ->color(fn (array $record): string => $record['entry']->isOwner ? 'primary' : 'gray')
                    // State, not a format callback: the owner has no pivot row,
                    // and Filament skips formatting an empty state.
                    ->state(fn (array $record): string => $record['entry']->roleLabel()),
                Tables\Columns\TextColumn::make('status')
                    ->label(__('workspaces.table.status'))
                    ->badge()
                    // The identity cell already dates the invitation, so a phone
                    // loses the pill without losing the fact.
                    ->visibleFrom('sm')
                    ->color(fn (array $record): string => $record['entry']->isExpired() ? 'danger' : 'info')
                    // Empty string, not null: Filament renders no badge for a
                    // blank state, so joined members keep a clean cell.
                    ->state(fn (array $record): string => match (true) {
                        $record['entry']->member !== null => '',
                        $record['entry']->isExpired() => __('workspaces.table.invite_expired'),
                        default => __('workspaces.table.invite_pending'),
                    }),
            ])
            ->recordActions([
                ActionGroup::make([
                    $this->updateWorkspaceRoleAction(),
                    $this->resendWorkspaceInvitationAction(),
                    $this->removeWorkspaceMemberAction(),
                    $this->revokeWorkspaceInvitationAction(),
                    $this->leaveWorkspaceAction(),
                ]),
            ]);
    }

    /**
     * @return LengthAwarePaginator<string, covariant array<string, mixed>>
     */
    private function roster(?string $search, int|string $page, int|string $recordsPerPage): LengthAwarePaginator
    {
        $entries = resolve(RosterQuery::class)->paginate($this->workspace, (string) $search, (int) $page, (int) $recordsPerPage);

        return $entries->setCollection($entries->getCollection()->mapWithKeys(fn (RosterEntry $entry): array => [$entry->id => [
            '__key' => $entry->id,
            'entry' => $entry,
            'name' => $entry->member?->name,
            'email' => $entry->email,
            'role' => $entry->role,
            'avatar_url' => $entry->member instanceof User ? Filament::getUserAvatarUrl($entry->member) : null,
            'subtitle' => $entry->subtitle(),
        ]]));
    }

    /**
     * @param  array<string, mixed>|null  $record
     */
    private function isMember(?array $record): bool
    {
        return $record !== null && $record['entry']->member !== null;
    }

    /**
     * @param  array<string, mixed>|null  $record
     */
    private function isInvitation(?array $record): bool
    {
        return $record !== null && $record['entry']->member === null;
    }

    /**
     * @param  array<string, mixed>  $record
     */
    private function recordKey(array $record): string
    {
        return (string) $record['__key'];
    }

    /**
     * The record key arrives from the client, so the workspace boundary is asserted
     * again here: a foreign or mistyped key is a 403, never a silent write to
     * somebody else's workspace.
     *
     * @param  array<string, mixed>|null  $record
     */
    private function findMember(?array $record): User
    {
        abort_unless($this->isMember($record) && $record !== null, 403);

        $member = User::query()
            ->whereKey($this->recordKey($record))
            ->where(function (EloquentBuilder $query): void {
                $query
                    ->whereKey($this->workspace->user_id)
                    ->orWhereExists(fn (QueryBuilder $exists): QueryBuilder => $exists
                        ->from('workspace_user')
                        ->whereColumn('workspace_user.user_id', 'users.id')
                        ->where('workspace_user.workspace_id', $this->workspace->id));
            })
            ->first();

        abort_unless($member instanceof User, 403);

        return $member;
    }

    /**
     * @param  array<string, mixed>|null  $record
     */
    private function findInvitation(?array $record): WorkspaceInvitation
    {
        abort_unless($this->isInvitation($record) && $record !== null, 403);

        $invitation = WorkspaceInvitation::query()
            ->whereKey($this->recordKey($record))
            ->where('workspace_id', $this->workspace->id)
            ->first();

        abort_unless($invitation instanceof WorkspaceInvitation, 403);

        return $invitation;
    }

    private function updateWorkspaceRoleAction(): Action
    {
        return Action::make('updateWorkspaceRole')
            ->label(__('workspaces.actions.update_workspace_role'))
            ->icon('lucide-circle-user')
            ->visible(fn (?array $record): bool => $record !== null && Gate::check('changeRoleOf', [$this->workspace, $record['entry']]))
            ->modalHeading(__('workspaces.actions.update_workspace_role'))
            ->modalDescription(fn (array $record): string => __('workspaces.modals.update_workspace_role.description', [
                'name' => $record['name'],
                'email' => $record['email'],
            ]))
            ->modalWidth('lg')
            ->modalSubmitActionLabel(__('workspaces.actions.save'))
            ->schema([
                Radio::make('role')
                    ->label(__('workspaces.form.role.label'))
                    ->required()
                    ->markAsRequired(false)
                    ->options(fn (): array => RoleOptions::assignable($this->authUser(), $this->workspace))
                    ->in(fn (): array => array_keys(RoleOptions::assignable($this->authUser(), $this->workspace)))
                    ->descriptions(RoleOptions::descriptions())
                    ->hintAction(RoleOptions::compareAction())
                    ->default(fn (array $record): string => (string) $record['role'])
                    ->rules([
                        fn (array $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                            $touchesAdminStatus = WorkspaceRole::keyIsAdmin(is_string($value) ? $value : null)
                                || WorkspaceRole::keyIsAdmin((string) $record['role']);

                            if ($touchesAdminStatus && ! Gate::check('promoteToAdmin', $this->workspace)) {
                                $fail(__('workspaces.validation.only_owner_promotes_admins'));
                            }
                        },
                    ]),
            ])
            ->action(function (?array $record, array $data): void {
                $member = $this->findMember($record);

                try {
                    resolve(UpdateWorkspaceMemberRole::class)->update(
                        $this->authUser(),
                        $this->workspace,
                        (string) $member->getKey(),
                        $data['role'],
                    );

                    $this->sendNotification(__('workspaces.notifications.role_updated.success'));
                } catch (AuthorizationException) {
                    $this->sendNotification(
                        __('workspaces.notifications.permission_denied.cannot_promote_to_admin'),
                        type: 'danger'
                    );
                }

                $this->resetTable();
            });
    }

    private function removeWorkspaceMemberAction(): Action
    {
        return Action::make('removeWorkspaceMember')
            ->label(__('workspaces.actions.remove_workspace_member'))
            ->icon('lucide-user-minus')
            ->color('danger')
            ->modalDescription(fn (array $record): string => Feature::active(EmailIntegration::class)
                ? __('workspaces.modals.remove_workspace_member.mailbox_notice', ['name' => $record['name']])
                : __('filament-actions::modal.confirmation'))
            ->requiresConfirmation()
            ->visible(fn (?array $record): bool => $record !== null && Gate::check('removeFromRoster', [$this->workspace, $record['entry']]))
            ->action(function (?array $record): void {
                $member = $this->findMember($record);

                try {
                    resolve(RemoveWorkspaceMember::class)->remove($this->authUser(), $this->workspace, $member);
                    $this->sendNotification(__('workspaces.notifications.workspace_member_removed.success'));
                } catch (AuthorizationException) {
                    $this->sendNotification(__('workspaces.notifications.permission_denied.cannot_remove_workspace_member'), type: 'danger');
                } catch (ValidationException $exception) {
                    $this->sendNotification($exception->validator->errors()->first(), type: 'danger');
                }

                $this->resetTable();
            });
    }

    private function leaveWorkspaceAction(): LeaveWorkspaceAction
    {
        // Hidden on the owner row: RemoveWorkspaceMember always rejects the owner,
        // so showing it could only ever produce an error.
        return LeaveWorkspaceAction::make()
            ->visible(fn (?array $record): bool => $this->isMember($record)
                && ! $record['entry']->isOwner
                && $record['entry']->member->is($this->authUser()));
    }

    private function resendWorkspaceInvitationAction(): Action
    {
        return Action::make('resendWorkspaceInvitation')
            ->label(__('workspaces.actions.resend_workspace_invitation'))
            ->icon('lucide-send')
            ->requiresConfirmation()
            ->visible(fn (?array $record): bool => $this->isInvitation($record)
                && Gate::check('updateWorkspaceMember', $this->workspace))
            ->action(function (?array $record): void {
                $notice = resolve(ResendWorkspaceInvitation::class)->execute($this->authUser(), $this->findInvitation($record));

                $this->sendNotification($notice->title, $notice->body, $notice->status);
                $this->resetTable();
            });
    }

    private function revokeWorkspaceInvitationAction(): Action
    {
        return Action::make('revokeWorkspaceInvitation')
            ->label(__('workspaces.actions.revoke_workspace_invitation'))
            ->icon('lucide-circle-x')
            ->color('danger')
            ->requiresConfirmation()
            ->visible(fn (?array $record): bool => $this->isInvitation($record)
                && Gate::check('removeWorkspaceMember', $this->workspace))
            ->action(function (?array $record): void {
                resolve(RevokeWorkspaceInvitation::class)->execute($this->authUser(), $this->findInvitation($record));

                $this->sendNotification(__('workspaces.notifications.workspace_invitation_revoked.success'));
                $this->resetTable();
            });
    }

    public function render(): View
    {
        return view('livewire.app.workspaces.workspace-members');
    }
}
