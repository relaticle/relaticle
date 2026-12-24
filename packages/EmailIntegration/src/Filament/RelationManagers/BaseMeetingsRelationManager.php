<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Filament\RelationManagers;

use App\Enums\WorkspaceCapability;
use App\Filament\Components\Tables\RelatedRecordColumns;
use App\Models\Company;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\Column;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Relaticle\EmailIntegration\Actions\LinkMeetingToRecordAction;
use Relaticle\EmailIntegration\Actions\UnlinkMeetingFromRecordAction;
use Relaticle\EmailIntegration\Enums\AttendeeResponseStatus;
use Relaticle\EmailIntegration\Filament\Infolists\MeetingDetailInfolist;
use Relaticle\EmailIntegration\Models\Meeting;
use Relaticle\EmailIntegration\Models\Scopes\VisibleMeetingScope;
use Relaticle\EmailIntegration\Services\EmailVisibilityService;
use Relaticle\EmailIntegration\Services\MeetingRespondentResolver;

abstract class BaseMeetingsRelationManager extends RelationManager
{
    protected static string $relationship = 'meetings';

    protected static string|\BackedEnum|null $icon = 'lucide-calendar';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('filament/relation-managers/meetings.title');
    }

    protected static function getModelLabel(): ?string
    {
        return __('filament/relation-managers/meetings.label');
    }

    protected static function getPluralModelLabel(): ?string
    {
        return __('filament/relation-managers/meetings.plural_label');
    }

    public function table(Table $table): Table
    {
        return $table
            // `workspace` is read per row by MeetingPolicy; eager-load it to avoid a lazy load.
            ->modifyQueryUsing(function (Builder $query): Builder {
                $user = auth()->user();

                if ($user instanceof User) {
                    $query->withGlobalScope('visible', new VisibleMeetingScope($user));

                    // Choose from this record's visible copies before pagination. Missing UIDs remain separate.
                    $identity = "COALESCE('uid:' || NULLIF(meetings.ical_uid, ''), 'id:' || meetings.id)";
                    $copies = (clone $query)
                        ->select('meetings.id')
                        ->distinct([DB::raw($identity), 'meetings.starts_at'])
                        ->reorder()
                        ->orderByRaw($identity)
                        ->oldest('meetings.starts_at')
                        ->orderByRaw('CASE WHEN meetings.connected_account_id IN (SELECT id FROM connected_accounts WHERE user_id = ?) THEN 0 ELSE 1 END', [$user->getKey()])
                        ->orderBy('meetings.id');

                    $query->whereIn('meetings.id', $copies);
                }

                if ($this->hidesOwnerMailbox()) {
                    $query->whereRaw('0 = 1');
                }

                return $query->with(['workspace', 'attendees.contact', 'connectedAccount.user']);
            })
            ->columns($this->meetingColumns())
            ->defaultSort('starts_at', 'desc')
            ->emptyStateIcon(fn (): string => $this->hidesOwnerMailbox()
                ? 'lucide-shield-check'
                : 'lucide-calendar')
            ->emptyStateHeading(fn (): ?string => $this->recordMailboxHiddenCopy()['heading'] ?? null)
            ->emptyStateDescription(fn (): ?string => $this->recordMailboxHiddenCopy()['description'] ?? null)
            ->filters([
                Filter::make('upcoming')
                    ->query(fn (Builder $query): Builder => $query->where('starts_at', '>=', now())),
                Filter::make('past')
                    ->query(fn (Builder $query): Builder => $query->where('starts_at', '<', now())),
            ])
            ->recordActions([
                ActionGroup::make([
                    MeetingDetailInfolist::viewAction(),
                    Action::make('linkToRecord')
                        ->label(__('filament/relation-managers/meetings.actions.link_to_record.label'))
                        ->icon('lucide-link')
                        ->color('gray')
                        ->authorize(fn (Meeting $record): bool => $this->authUser()->hasWorkspaceCapability($record->workspace_id, WorkspaceCapability::RecordsUpdate))
                        ->schema(MeetingDetailInfolist::linkRecordFields())
                        ->action(function (array $data, Meeting $record): void {
                            resolve(LinkMeetingToRecordAction::class)
                                ->execute($this->authUser(), $record, $this->resolveRecord((string) $data['target_type'], (string) $data['target_id']));

                            Notification::make()
                                ->success()
                                ->title(__('filament/relation-managers/meetings.notifications.linked.title'))
                                ->send();
                        }),
                    Action::make('unlinkFromRecord')
                        ->label(__('filament/relation-managers/meetings.actions.unlink_from_record.label'))
                        ->icon('lucide-unlink')
                        ->color('danger')
                        ->visible(fn (Meeting $record): bool => $record->isLinkedTo($this->getOwnerRecord()))
                        ->authorize(fn (): bool => $this->authUser()->can('update', $this->getOwnerRecord()))
                        ->requiresConfirmation()
                        ->action(function (Meeting $record): void {
                            resolve(UnlinkMeetingFromRecordAction::class)
                                ->execute($this->authUser(), $record, $this->getOwnerRecord());

                            Notification::make()
                                ->success()
                                ->title(__('filament/relation-managers/meetings.notifications.unlinked.title'))
                                ->send();
                        }),
                ]),
            ]);
    }

    /** @return array<int, Column> */
    private function meetingColumns(): array
    {
        return RelatedRecordColumns::forPhone([
            TextColumn::make('title')
                ->label(__('filament/relation-managers/meetings.columns.title.label'))
                ->searchable()
                ->limit(60),
            TextColumn::make('starts_at')
                ->label(__('filament/relation-managers/meetings.columns.starts_at.label'))
                ->isoDateTime('ll · LT')
                ->sortable(),
            ViewColumn::make('attendees')
                ->label(__('filament/relation-managers/meetings.columns.attendees_count.label'))
                ->view('email-integration::filament.tables.columns.meeting-participants-stack')
                ->visibleFrom('sm'),
            TextColumn::make('status')
                ->label(__('filament/relation-managers/meetings.columns.status.label'))
                ->badge()
                ->visibleFrom('sm'),
            TextColumn::make('response_status')
                ->label(__('filament/relation-managers/meetings.columns.response_status.label'))
                ->state(function (Meeting $record): ?AttendeeResponseStatus {
                    $user = auth()->user();

                    return $user instanceof User
                        ? resolve(MeetingRespondentResolver::class)->viewerResponseStatus($user, $record)
                        : null;
                })
                ->badge(),
        ]);
    }

    private function resolveRecord(string $type, string $id): Model
    {
        $workspaceId = filament()->getTenant()?->getKey();

        return match ($type) {
            'People' => People::query()->where('workspace_id', $workspaceId)->findOrFail($id),
            'Company' => Company::query()->where('workspace_id', $workspaceId)->findOrFail($id),
            'Opportunity' => Opportunity::query()->where('workspace_id', $workspaceId)->findOrFail($id),
            default => throw new \InvalidArgumentException("Unsupported type: {$type}"),
        };
    }

    private function hidesOwnerMailbox(): bool
    {
        return resolve(EmailVisibilityService::class)->hidesRecordMailbox($this->getOwnerRecord());
    }

    /**
     * @return array{heading: string, description: string}|null
     */
    private function recordMailboxHiddenCopy(): ?array
    {
        $record = $this->getOwnerRecord();

        if (! $record instanceof People && ! $record instanceof Company) {
            return null;
        }

        return resolve(EmailVisibilityService::class)->recordMailboxHiddenCopy($record);
    }

    private function authUser(): User
    {
        /** @var User */
        return auth()->user();
    }
}
