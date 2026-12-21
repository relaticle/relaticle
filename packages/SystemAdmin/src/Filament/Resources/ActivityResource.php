<?php

declare(strict_types=1);

namespace Relaticle\SystemAdmin\Filament\Resources;

use App\Enums\CreationSource;
use App\Models\ActivityLog\Activity;
use App\Models\ActivityLog\Scopes\WorkspaceScope;
use App\Models\User;
use App\Models\Workspace;
use Closure;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use Override;
use Relaticle\SystemAdmin\Filament\Resources\ActivityResource\Pages\ListActivities;
use Relaticle\SystemAdmin\Filament\Resources\ActivityResource\Pages\ViewActivity;
use Relaticle\SystemAdmin\Filament\Resources\SystemAdministrators\SystemAdministratorResource;
use Relaticle\SystemAdmin\Filament\Support\RecordLink;
use Relaticle\SystemAdmin\Filament\Support\ViewerTime;

final class ActivityResource extends Resource
{
    protected static ?string $model = Activity::class;

    protected static string|\BackedEnum|null $navigationIcon = 'lucide-clock';

    protected static string|\UnitEnum|null $navigationGroup = 'Dashboards';

    protected static ?int $navigationSort = 5;

    protected static ?string $navigationLabel = 'Activity';

    protected static ?string $modelLabel = 'Activity';

    protected static ?string $pluralModelLabel = 'Activity';

    protected static ?string $slug = 'activity';

    #[Override]
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withoutGlobalScope(WorkspaceScope::class);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(mixed $record): bool
    {
        return false;
    }

    public static function canDelete(mixed $record): bool
    {
        return false;
    }

    /**
     * @return array<string, class-string> Morph alias => Filament resource class
     */
    public static function causerResources(): array
    {
        return [
            'user' => UserResource::class,
            'system_administrator' => SystemAdministratorResource::class,
        ];
    }

    /**
     * @return array<string, class-string> Morph alias => Filament resource class
     */
    public static function subjectResources(): array
    {
        return [
            'company' => CompanyResource::class,
            'people' => PeopleResource::class,
            'opportunity' => OpportunityResource::class,
            'task' => TaskResource::class,
            'note' => NoteResource::class,
            'workspace' => WorkspaceResource::class,
            'user' => UserResource::class,
        ];
    }

    /**
     * A custom-attribute edit is logged under its own event name, but to an
     * administrator it is the same act as any other edit.
     */
    public static function eventLabel(?string $state): string
    {
        return match ($state) {
            null => '—',
            'custom_attribute_changes' => 'Updated',
            default => Str::headline($state),
        };
    }

    /**
     * The filters that read the same wherever activity is listed: what kind of
     * record moved, what happened to it, and when.
     *
     * @return list<Filter|SelectFilter>
     */
    public static function commonFilters(): array
    {
        return [
            SelectFilter::make('subject_type')
                ->label('Subject')
                ->options([
                    'company' => 'Company',
                    'people' => 'People',
                    'opportunity' => 'Opportunity',
                    'task' => 'Task',
                    'note' => 'Note',
                    'workspace' => 'Workspace',
                ]),
            SelectFilter::make('event')
                ->options([
                    'created' => 'Created',
                    'updated' => 'Updated',
                    'deleted' => 'Deleted',
                    'registered' => 'Registered',
                ]),
            SelectFilter::make('source')
                ->options(CreationSource::class)
                ->query(fn (Builder $query, array $data): Builder => $query->when(
                    CreationSource::tryFrom((string) ($data['value'] ?? '')),
                    fn (Builder $query, CreationSource $source): Builder => $query->fromSource($source),
                )),
            Filter::make('created_at')
                ->schema([
                    DatePicker::make('from')->label('From'),
                    DatePicker::make('until')->label('Until'),
                ])
                /**
                 * The picked dates are days on the administrator's calendar,
                 * which is what the table renders too, so they widen to that
                 * day's UTC bounds rather than being compared with whereDate.
                 */
                ->query(fn (Builder $query, array $data): Builder => $query
                    ->when(filled($data['from'] ?? null), fn (Builder $q): Builder => $q->where('activity_log.created_at', '>=', ViewerTime::startOfDayUtc((string) $data['from'])))
                    ->when(filled($data['until'] ?? null), fn (Builder $q): Builder => $q->where('activity_log.created_at', '<=', ViewerTime::endOfDayUtc((string) $data['until'])))),
        ];
    }

    /**
     * Only users cause activity, so the filter matches on the user morph rather
     * than the key alone. Which users are worth listing depends on the caller.
     *
     * @param  Closure(): array<string, string>  $options
     */
    public static function causerFilter(Closure $options): SelectFilter
    {
        return SelectFilter::make('causer')
            ->label('User')
            ->options($options)
            ->searchable()
            ->query(fn (Builder $query, array $data): Builder => filled($data['value'] ?? null)
                ? $query->where('causer_type', 'user')->where('causer_id', $data['value'])
                : $query);
    }

    #[Override]
    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['workspace', 'causer', 'subject']))
            ->columns([
                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable(),
                TextColumn::make('workspace.name')
                    ->label('Workspace')
                    ->placeholder('—')
                    ->sortable()
                    ->color('primary')
                    ->url(RecordLink::to(WorkspaceResource::class, 'workspace')),
                TextColumn::make('causer.name')
                    ->label('User')
                    ->placeholder('System')
                    ->color('primary')
                    ->url(RecordLink::toMorph(self::causerResources(), 'causer_type', 'causer_id')),
                TextColumn::make('source')
                    ->badge()
                    ->placeholder('—'),
                TextColumn::make('subject_type')
                    ->label('Subject')
                    ->badge()
                    ->color('gray')
                    ->formatStateUsing(function (?string $state, Activity $record): string {
                        if ($state === null) {
                            return '—';
                        }

                        $name = self::subjectName($record);

                        return $name === null ? ucfirst($state) : ucfirst($state).': '.$name;
                    })
                    ->url(RecordLink::toMorph(self::subjectResources(), 'subject_type', 'subject_id')),
                TextColumn::make('event')
                    ->badge()
                    ->color(fn (?string $state): string => match ($state) {
                        'created' => 'success',
                        'deleted' => 'danger',
                        default => 'gray',
                    })
                    ->formatStateUsing(self::eventLabel(...)),
                TextColumn::make('description')
                    ->limit(60)
                    ->wrap(),
            ])
            ->filters([
                SelectFilter::make('workspace_id')
                    ->label('Workspace')
                    ->options(fn (): array => Workspace::query()->orderBy('name')->pluck('name', 'id')->all())
                    ->searchable(),
                self::causerFilter(fn (): array => User::query()->orderBy('name')->pluck('name', 'id')->all()),
                ...self::commonFilters(),
            ])
            ->recordActions([
                ViewAction::make(),
            ]);
    }

    #[Override]
    public static function getPages(): array
    {
        return [
            'index' => ListActivities::route('/'),
            'view' => ViewActivity::route('/{record}'),
        ];
    }

    #[Override]
    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make([
                    TextEntry::make('created_at')->dateTime(),
                    TextEntry::make('event')
                        ->badge()
                        ->color(fn (?string $state): string => match ($state) {
                            'created' => 'success',
                            'deleted' => 'danger',
                            default => 'gray',
                        })
                        ->formatStateUsing(self::eventLabel(...)),
                    TextEntry::make('workspace.name')
                        ->label('Workspace')
                        ->placeholder('—')
                        ->color('primary')
                        ->url(RecordLink::to(WorkspaceResource::class, 'workspace')),
                    TextEntry::make('causer.name')
                        ->label('User')
                        ->placeholder(fn (Activity $record): string => $record->causer_id === null ? 'System' : 'Deleted user #'.$record->causer_id)
                        ->color('primary')
                        ->url(RecordLink::toMorph(self::causerResources(), 'causer_type', 'causer_id')),
                    TextEntry::make('source')
                        ->badge()
                        ->placeholder('—'),
                    TextEntry::make('subject_type')
                        ->label('Subject')
                        ->formatStateUsing(function (?string $state, Activity $record): string {
                            if ($state === null) {
                                return '—';
                            }

                            $name = self::subjectName($record);

                            return $name === null
                                ? ucfirst($state).' #'.$record->subject_id
                                : ucfirst($state).': '.$name;
                        })
                        ->color('primary')
                        ->url(RecordLink::toMorph(self::subjectResources(), 'subject_type', 'subject_id')),
                    TextEntry::make('replaced_by')
                        ->label('Replaced by')
                        ->visible(fn (Activity $record): bool => self::replacementSignup($record) instanceof Activity)
                        ->state(function (Activity $record): ?string {
                            $replacement = self::replacementSignup($record);

                            return $replacement instanceof Activity
                                ? Str::headline((string) $replacement->properties?->get('method')).' sign-up: '.($replacement->causer?->getAttribute('name') ?? 'User #'.$replacement->subject_id)
                                : null;
                        })
                        ->color('primary')
                        ->url(fn (Activity $record): ?string => ($replacement = self::replacementSignup($record)) instanceof Activity
                            ? UserResource::getUrl('view', ['record' => $replacement->subject_id])
                            : null),
                    TextEntry::make('description')->columnSpanFull(),
                ])->columns(2)->columnSpanFull(),
                Section::make('Changes')
                    ->schema([
                        TextEntry::make('changes')
                            ->hiddenLabel()
                            ->listWithLineBreaks()
                            ->bulleted()
                            ->limit(500)
                            ->placeholder('No field changes recorded.')
                            ->state(fn (Activity $record): array => self::buildChangeSummary($record))
                            ->columnSpanFull(),
                    ])
                    ->columnSpanFull(),
            ]);
    }

    /**
     * The subject's display name: CRM records and workspaces/users use `name`,
     * tasks and notes use `title`. Soft-deleted subjects still resolve
     * (the activity relation loads trashed models); null only when the
     * subject was hard-deleted or has neither attribute.
     */
    public static function subjectName(Activity $record): ?string
    {
        $subject = $record->subject;

        if ($subject === null) {
            return null;
        }

        $name = $subject->getAttribute('name') ?? $subject->getAttribute('title');

        return is_string($name) && $name !== '' ? Str::limit($name, 40) : null;
    }

    /**
     * The provider sign-up that deleted this activity's user because it never claimed its address.
     */
    private static function replacementSignup(Activity $record): ?Activity
    {
        if ($record->subject_type !== 'user' || $record->subject_id === null || $record->subject !== null) {
            return null;
        }

        return once(fn (): ?Activity => Activity::query()
            ->withoutGlobalScope(WorkspaceScope::class)
            ->where('log_name', Activity::SIGNUP_LOG)
            ->where('properties->'.Activity::REPLACED_USER_PROPERTY, $record->subject_id)
            ->with('causer')
            ->first());
    }

    /**
     * @return array<int, string>
     */
    public static function buildChangeSummary(Activity $record): array
    {
        // Spatie activitylog v5 stores trait-logged native diffs in `attribute_changes`,
        // while manual `activity()->withProperties()` calls (custom-attribute edits, etc.)
        // use `properties`. Merge both, mirroring the timeline's ActivityLogSource.
        /** @var array<string, mixed> $properties */
        $properties = [
            ...($record->properties?->toArray() ?? []),
            ...($record->attribute_changes?->toArray() ?? []),
        ];

        if (isset($properties['custom_attribute_changes']) && is_array($properties['custom_attribute_changes'])) {
            return collect($properties['custom_attribute_changes'])
                ->map(function (array $change): string {
                    $label = (string) ($change['label'] ?? $change['code'] ?? 'Field');
                    $old = self::stringifyValue($change['old'] ?? null);
                    $new = self::stringifyValue($change['new'] ?? null);

                    return "{$label}: {$old} → {$new}";
                })
                ->values()
                ->all();
        }

        if (isset($properties['attributes']) && is_array($properties['attributes'])) {
            /** @var array<string, mixed> $new */
            $new = $properties['attributes'];
            /** @var array<string, mixed> $old */
            $old = is_array($properties['old'] ?? null) ? $properties['old'] : [];

            return collect($new)
                ->map(fn (mixed $value, string $key): string => sprintf(
                    '%s: %s → %s',
                    Str::headline($key),
                    self::stringifyValue($old[$key] ?? null),
                    self::stringifyValue($value),
                ))
                ->values()
                ->all();
        }

        if (isset($properties['old']) && is_array($properties['old']) && ! isset($properties['attributes'])) {
            /** @var array<string, mixed> $old */
            $old = $properties['old'];

            return collect($old)
                ->map(fn (mixed $value, string $key): string => sprintf(
                    '%s: %s → %s',
                    Str::headline($key),
                    self::stringifyValue($value),
                    self::stringifyValue(null),
                ))
                ->values()
                ->all();
        }

        return collect($properties)
            ->except(Activity::SOURCE_PROPERTY)
            ->map(fn (mixed $value, string $key): string => Str::headline($key).': '.self::stringifyValue($value))
            ->values()
            ->all();
    }

    private static function stringifyValue(mixed $value): string
    {
        if (is_array($value)) {
            return (string) ($value['label'] ?? json_encode($value));
        }

        if ($value === null || $value === '') {
            return '—';
        }

        return is_bool($value) ? ($value ? 'true' : 'false') : (string) $value;
    }
}
