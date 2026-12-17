<?php

declare(strict_types=1);

namespace Relaticle\SystemAdmin\Filament\Resources;

use App\Enums\BillingStatus;
use App\Enums\OnboardingReferralSource;
use App\Enums\OnboardingUseCase;
use App\Enums\Plan;
use App\Models\Workspace;
use App\Rules\ValidWorkspaceSlug;
use Carbon\CarbonInterface;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Override;
use Relaticle\EmailIntegration\EmailIntegrationServiceProvider;
use Relaticle\SystemAdmin\Filament\Resources\WorkspaceResource\Pages\CreateWorkspace;
use Relaticle\SystemAdmin\Filament\Resources\WorkspaceResource\Pages\EditWorkspace;
use Relaticle\SystemAdmin\Filament\Resources\WorkspaceResource\Pages\ListWorkspaces;
use Relaticle\SystemAdmin\Filament\Resources\WorkspaceResource\Pages\ViewWorkspace;
use Relaticle\SystemAdmin\Filament\Resources\WorkspaceResource\RelationManagers\ActivityRelationManager;
use Relaticle\SystemAdmin\Filament\Resources\WorkspaceResource\RelationManagers\CompaniesRelationManager;
use Relaticle\SystemAdmin\Filament\Resources\WorkspaceResource\RelationManagers\ConversationsRelationManager;
use Relaticle\SystemAdmin\Filament\Resources\WorkspaceResource\RelationManagers\ImportsRelationManager;
use Relaticle\SystemAdmin\Filament\Resources\WorkspaceResource\RelationManagers\MailboxesRelationManager;
use Relaticle\SystemAdmin\Filament\Resources\WorkspaceResource\RelationManagers\MembersRelationManager;
use Relaticle\SystemAdmin\Filament\Resources\WorkspaceResource\RelationManagers\NotesRelationManager;
use Relaticle\SystemAdmin\Filament\Resources\WorkspaceResource\RelationManagers\OpportunitiesRelationManager;
use Relaticle\SystemAdmin\Filament\Resources\WorkspaceResource\RelationManagers\PeopleRelationManager;
use Relaticle\SystemAdmin\Filament\Resources\WorkspaceResource\RelationManagers\TasksRelationManager;
use Relaticle\SystemAdmin\Filament\Support\QueuePurge;
use Relaticle\SystemAdmin\Filament\Support\RecordLink;
use Relaticle\SystemAdmin\Metrics\Scopes\AbuseSuspect;
use Relaticle\SystemAdmin\Metrics\Scopes\CustomerWorkspace;
use Relaticle\SystemAdmin\Metrics\Scopes\FormedHabit;
use Relaticle\SystemAdmin\Metrics\Scopes\InternalWorkspace;
use Relaticle\SystemAdmin\Metrics\Scopes\StuckAfterSetup;
use Relaticle\SystemAdmin\Metrics\WorkspaceJourney;
use Relaticle\SystemAdmin\Support\Extensions;

final class WorkspaceResource extends Resource
{
    protected static ?string $model = Workspace::class;

    protected static string|\BackedEnum|null $navigationIcon = 'lucide-users';

    protected static string|\UnitEnum|null $navigationGroup = 'User Management';

    protected static ?int $navigationSort = 2;

    protected static ?string $modelLabel = 'Workspace';

    protected static ?string $pluralModelLabel = 'Workspaces';

    protected static ?string $slug = 'workspaces';

    private static function accessLabel(Workspace $record): string
    {
        return $record->billingStatus()->grantsAccess() ? 'Active' : 'Paused';
    }

    /**
     * @return Builder<Workspace>
     */
    #[Override]
    public static function getEloquentQuery(): Builder
    {
        // billingStatus() reads the subscriptions relation per row.
        return parent::getEloquentQuery()->with('subscriptions');
    }

    public static function getNavigationBadge(): ?string
    {
        $count = self::getModel()::query()->count();

        return $count > 0 ? (string) $count : null;
    }

    #[Override]
    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('user_id')
                    ->relationship('owner', 'name')
                    ->disabled(fn (string $operation): bool => $operation === 'edit' && ! auth('sysadmin')->user()?->role->canManageCustomerAccess())
                    ->dehydrated()
                    ->label('Owner')
                    ->searchable()
                    ->required(),
                TextInput::make('name')
                    ->required()
                    ->maxLength(255),
                TextInput::make('slug')
                    ->required()
                    ->rules([fn (?Workspace $record): ValidWorkspaceSlug => new ValidWorkspaceSlug(ignoreValue: $record?->slug)])
                    ->unique(ignoreRecord: true)
                    ->maxLength(255),
                Toggle::make('personal_workspace')
                    ->disabled(fn (string $operation): bool => $operation === 'edit' && ! auth('sysadmin')->user()?->role->canManageCustomerAccess())
                    ->dehydrated()
                    ->required(),
            ]);
    }

    #[Override]
    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make([
                    TextEntry::make('name'),
                    TextEntry::make('slug'),
                    TextEntry::make('owner.name')
                        ->label('Owner')
                        ->color('primary')
                        ->url(RecordLink::to(UserResource::class, 'owner')),
                    IconEntry::make('personal_workspace')
                        ->label('Personal')
                        ->boolean(),
                    TextEntry::make('billing_status')
                        ->label('Billing')
                        ->state(fn (Workspace $record): BillingStatus => $record->displayBillingStatus())
                        ->tooltip(fn (BillingStatus $state): string => $state->getDescription())
                        ->badge()
                        ->visible(BillingStatus::billingEnabled(...)),
                    TextEntry::make('plan')
                        ->label('Plan')
                        ->state(fn (Workspace $record): string => $record->currentPlanLabel())
                        ->color(fn (Workspace $record): string => $record->currentPlan()?->getColor() ?? 'gray')
                        ->badge()
                        ->visible(BillingStatus::billingEnabled(...)),
                    TextEntry::make('access')
                        ->label('Hosted access')
                        ->state(self::accessLabel(...))
                        ->color(fn (Workspace $record): string => $record->billingStatus()->grantsAccess() ? 'success' : 'danger')
                        ->badge()
                        ->visible(BillingStatus::billingEnabled(...)),
                    ...resolve(Extensions::class)->workspaceEntries(),
                    TextEntry::make('pro_trial_used_at')
                        ->label('Trial started')
                        ->dateTime()
                        ->visible(fn (Workspace $record): bool => BillingStatus::billingEnabled() && $record->pro_trial_used_at !== null),
                    TextEntry::make('paused_at')
                        ->dateTime()
                        ->visible(fn (Workspace $record): bool => BillingStatus::billingEnabled() && $record->paused_at !== null && ! $record->billingStatus()->grantsAccess()),
                    TextEntry::make('trial_ends_at')
                        ->label('Trial Ends')
                        ->state(fn (Workspace $record): ?CarbonInterface => $record->billingStatus() === BillingStatus::Trialing
                            ? $record->trial_ends_at
                            : $record->subscription()?->trial_ends_at)
                        ->dateTime()
                        ->visible(fn (Workspace $record): bool => BillingStatus::billingEnabled() && $record->displayBillingStatus() === BillingStatus::Trialing),
                    TextEntry::make('onboarding_use_case')
                        ->label('Use Case')
                        ->badge()
                        ->placeholder('—'),
                    TextEntry::make('onboarding_context')
                        ->label('Use Case Details')
                        ->badge()
                        ->formatStateUsing(self::contextLabel(...))
                        ->placeholder('—'),
                    TextEntry::make('onboarding_other_use_case')
                        ->label('What They Track')
                        ->placeholder('—'),
                    TextEntry::make('onboarding_referral_source')
                        ->label('Referral Source')
                        ->badge()
                        ->placeholder('—'),
                    TextEntry::make('onboarding_referral_detail')
                        ->label('Referral Assistant')
                        ->formatStateUsing(self::referralDetailLabel(...))
                        ->placeholder('—'),
                    TextEntry::make('onboarding_referral_prompt')
                        ->label('What They Asked')
                        ->placeholder('—'),
                    TextEntry::make('created_at')
                        ->dateTime(),
                    TextEntry::make('updated_at')
                        ->dateTime(),
                ])->columnSpanFull()->columns(),
                Section::make('Journey')
                    ->columnSpanFull()
                    ->columns(2)
                    ->schema(array_map(
                        fn (string $label): TextEntry => TextEntry::make('journey_'.str($label)->slug('_'))
                            ->label($label)
                            ->state(fn (Workspace $record): string => WorkspaceJourney::facts($record)[$label]),
                        [
                            'Signed up', 'Signup method', 'First own record', 'Active days (30d)', 'Typed chat messages', 'Credits used this period', 'Internal',
                            ...(EmailIntegrationServiceProvider::enabled() ? ['Connected mailboxes'] : []),
                        ],
                    )),
            ]);
    }

    public static function contextLabel(Workspace $record, string $state): string
    {
        return $record->onboarding_use_case?->getSubOptions()[$state] ?? $state;
    }

    public static function referralDetailLabel(Workspace $record, string $state): string
    {
        return $record->onboarding_referral_source?->getSubOptions()[$state] ?? $state;
    }

    #[Override]
    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('name')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('slug')
                    ->searchable()
                    ->sortable()
                    ->toggleable(),
                TextColumn::make('owner.name')
                    ->label('Owner')
                    ->searchable()
                    ->sortable()
                    ->color('primary')
                    ->url(RecordLink::to(UserResource::class, 'owner')),
                IconColumn::make('personal_workspace')
                    ->label('Personal')
                    ->boolean(),
                TextColumn::make('billing_status')
                    ->label('Billing')
                    ->state(fn (Workspace $record): BillingStatus => $record->displayBillingStatus())
                    ->tooltip(fn (BillingStatus $state): string => $state->getDescription())
                    ->badge()
                    ->visible(BillingStatus::billingEnabled(...)),
                TextColumn::make('plan')
                    ->label('Plan')
                    ->state(fn (Workspace $record): string => $record->currentPlanLabel())
                    ->color(fn (Workspace $record): string => $record->currentPlan()?->getColor() ?? 'gray')
                    ->badge()
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->visible(BillingStatus::billingEnabled(...)),
                TextColumn::make('access')
                    ->label('Hosted access')
                    ->state(self::accessLabel(...))
                    ->color(fn (Workspace $record): string => $record->billingStatus()->grantsAccess() ? 'success' : 'danger')
                    ->badge()
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->visible(BillingStatus::billingEnabled(...)),
                TextColumn::make('onboarding_use_case')
                    ->label('Use Case')
                    ->badge()
                    ->sortable()
                    ->toggleable()
                    ->placeholder('—'),
                TextColumn::make('onboarding_context')
                    ->label('Use Case Details')
                    ->badge()
                    ->formatStateUsing(self::contextLabel(...))
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->placeholder('—'),
                TextColumn::make('onboarding_other_use_case')
                    ->label('What They Track')
                    ->searchable()
                    ->wrap()
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->placeholder('—'),
                TextColumn::make('onboarding_referral_source')
                    ->label('Referral')
                    ->badge()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->placeholder('—'),
                TextColumn::make('onboarding_referral_detail')
                    ->label('Referral Assistant')
                    ->formatStateUsing(self::referralDetailLabel(...))
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->placeholder('—'),
                TextColumn::make('onboarding_referral_prompt')
                    ->label('What They Asked')
                    ->searchable()
                    ->wrap()
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->placeholder('—'),
                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable(),
                TextColumn::make('updated_at')
                    ->dateTime()
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('billing_status')
                    ->label('Billing')
                    ->options(BillingStatus::class)
                    ->multiple()
                    ->query(self::filterByBillingStatus(...))
                    ->visible(BillingStatus::billingEnabled(...)),
                SelectFilter::make('plan')
                    ->options(fn (): array => collect(Plan::cases())->mapWithKeys(fn (Plan $plan): array => [
                        $plan->value => $plan === Plan::Baseline ? __('billing.plans.legacy_free') : $plan->getLabel(),
                    ])->put('none', __('enums/plan.none'))->all())
                    ->query(fn (Builder $query, array $data): Builder => filled($data['value'] ?? null)
                        ? $query->withCurrentPlan(Plan::tryFrom($data['value']))
                        : $query)
                    ->visible(BillingStatus::billingEnabled(...)),
                SelectFilter::make('access')
                    ->label('Hosted access')
                    ->options(['active' => 'Active', 'paused' => 'Paused'])
                    ->query(fn (Builder $query, array $data): Builder => match ($data['value'] ?? null) {
                        'active' => $query->withHostedAccess(),
                        'paused' => $query->whereNot(fn (Builder $active): Builder => $active->withHostedAccess()),
                        default => $query,
                    })
                    ->visible(BillingStatus::billingEnabled(...)),
                TernaryFilter::make('personal_workspace')
                    ->label('Personal Workspace'),
                SelectFilter::make('onboarding_use_case')
                    ->label('Use Case')
                    ->options(OnboardingUseCase::class),
                SelectFilter::make('onboarding_referral_source')
                    ->label('Referral Source')
                    ->options(OnboardingReferralSource::class),
                SelectFilter::make('onboarding_referral_detail')
                    ->label('Referral Assistant')
                    ->options(OnboardingReferralSource::AI->getSubOptions()),
                TernaryFilter::make('internal')
                    ->label('Internal')
                    ->placeholder('All workspaces')
                    ->trueLabel('Ours: a system administrator or our own email domain')
                    ->falseLabel('Customers only')
                    ->queries(
                        true: function (Builder $query): Builder {
                            (new InternalWorkspace)->apply($query, $query->getModel());

                            return $query;
                        },
                        false: function (Builder $query): Builder {
                            (new CustomerWorkspace)->apply($query, $query->getModel());

                            return $query;
                        },
                        blank: fn (Builder $query): Builder => $query,
                    ),
                Filter::make('formed_habit')
                    ->label('Formed a habit')
                    ->toggle()
                    ->query(function (Builder $query): Builder {
                        (new FormedHabit)->apply($query, $query->getModel());

                        return $query;
                    }),
                Filter::make('abuse_suspect')
                    ->label('Abuse suspect')
                    ->toggle()
                    ->query(function (Builder $query): Builder {
                        (new AbuseSuspect)->apply($query, $query->getModel());

                        return $query;
                    }),
                Filter::make('connected_mailbox')
                    ->label('Connected a mailbox')
                    ->toggle()
                    ->visible(fn (): bool => EmailIntegrationServiceProvider::enabled())
                    ->query(fn (Builder $query): Builder => $query->withConnectedMailbox()),
                Filter::make('at_mailbox_cap')
                    ->label('At the mailbox cap')
                    ->toggle()
                    ->visible(fn (): bool => EmailIntegrationServiceProvider::enabled())
                    ->query(fn (Builder $query): Builder => $query->atMailboxCap()),
                Filter::make('stuck_after_setup')
                    ->label('Stuck after setup')
                    ->toggle()
                    ->query(function (Builder $query): Builder {
                        (new StuckAfterSetup)->apply($query, $query->getModel());

                        return $query;
                    }),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make()->action(null),
                ...resolve(Extensions::class)->workspaceTableActions(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    ...resolve(Extensions::class)->workspaceBulkActions(),
                    QueuePurge::bulkAction(),
                ]),
            ]);
    }

    /**
     * Rows whose derived billing badge is one of the selected statuses.
     *
     * The badge is computed per row in PHP, so the filter cannot read a column.
     * BillingStatus::applyToQuery() owns the translation, including the
     * precedence between statuses, and each selection is OR'd here.
     *
     * @param  Builder<Workspace>  $query
     * @param  array{values?: array<int, string>}  $data
     * @return Builder<Workspace>
     */
    private static function filterByBillingStatus(Builder $query, array $data): Builder
    {
        $statuses = array_filter(array_map(BillingStatus::tryFrom(...), $data['values'] ?? []));

        if ($statuses === []) {
            return $query;
        }

        return $query->where(function (Builder $anyStatus) use ($statuses): void {
            foreach ($statuses as $status) {
                $anyStatus->orWhere(fn (Builder $matching): Builder => $matching->withDisplayedBillingStatus($status));
            }
        });
    }

    #[Override]
    public static function getRelations(): array
    {
        return [
            MembersRelationManager::class,
            CompaniesRelationManager::class,
            PeopleRelationManager::class,
            TasksRelationManager::class,
            OpportunitiesRelationManager::class,
            NotesRelationManager::class,
            ConversationsRelationManager::class,
            ImportsRelationManager::class,
            MailboxesRelationManager::class,
            ...resolve(Extensions::class)->workspaceRelationManagers(),
            ActivityRelationManager::class,
        ];
    }

    #[Override]
    public static function getPages(): array
    {
        return [
            'index' => ListWorkspaces::route('/'),
            'create' => CreateWorkspace::route('/create'),
            'view' => ViewWorkspace::route('/{record}'),
            'edit' => EditWorkspace::route('/{record}/edit'),
        ];
    }
}
