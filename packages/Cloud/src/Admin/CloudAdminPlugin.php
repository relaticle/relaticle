<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Admin;

use App\Contracts\Entitlements;
use App\Enums\BillingStatus;
use App\Enums\SubscriptionType;
use App\Models\Workspace;
use Filament\Actions\Action;
use Filament\Contracts\Plugin;
use Filament\Infolists\Components\TextEntry;
use Filament\Panel;
use Illuminate\Support\Facades\Lang;
use Relaticle\Cloud\Admin\Filament\Pages\Overview;
use Relaticle\Cloud\Admin\Filament\RelationManagers\SubscriptionsRelationManager;
use Relaticle\Cloud\Admin\Filament\Resources\AiCreditBalanceResource;
use Relaticle\Cloud\Admin\Filament\Resources\AiCreditTransactions\AiCreditTransactionResource;
use Relaticle\Cloud\Admin\Filament\Resources\SubscriptionResource;
use Relaticle\Cloud\Admin\Filament\Support\EndTrial;
use Relaticle\Cloud\Admin\Filament\Support\ExtendTrial;
use Relaticle\Cloud\Admin\Filament\Support\ManagedPlan;
use Relaticle\Cloud\Admin\Filament\Widgets\Overview\AcquisitionTable;
use Relaticle\Cloud\Admin\Filament\Widgets\Overview\CohortTable;
use Relaticle\Cloud\Admin\Filament\Widgets\Overview\MoneyStats;
use Relaticle\Cloud\Admin\Filament\Widgets\Overview\ProblemsStats;
use Relaticle\Cloud\Admin\Filament\Widgets\Overview\ValueStats;
use Relaticle\Cloud\Billing\SubscriptionPayment;
use Relaticle\Ink\InkPlugin;
use Relaticle\SystemAdmin\Support\Extensions;

final class CloudAdminPlugin implements Plugin
{
    private const string THEME = 'packages/Cloud/resources/css/filament/admin/theme.css';

    public function getId(): string
    {
        return 'cloud-admin';
    }

    public function register(Panel $panel): void
    {
        $panel
            ->resources([
                SubscriptionResource::class,
                AiCreditBalanceResource::class,
                AiCreditTransactionResource::class,
            ])
            ->pages([Overview::class])
            ->widgets([
                MoneyStats::class,
                ValueStats::class,
                CohortTable::class,
                AcquisitionTable::class,
                ProblemsStats::class,
            ])
            // Staff write posts before the Blog flag publishes them, so authoring ignores the flag.
            ->plugin(InkPlugin::make());

        Extensions::addWorkspaceTableActions(static fn (): array => self::trialAndPlanActions());
        Extensions::addWorkspaceHeaderActions(static fn (): array => self::trialAndPlanActions());
        Extensions::addWorkspaceBulkActions(static fn (): array => [EndTrial::bulkAction()]);
        Extensions::addWorkspaceRelationManagers([SubscriptionsRelationManager::class]);
        Extensions::addWorkspaceEntries($this->billingEntries(...));
    }

    /** @return list<TextEntry> */
    private function billingEntries(): array
    {
        if (! BillingStatus::billingEnabled()) {
            return [];
        }

        $active = static fn (Workspace $record): bool => $record->billingStatus()->grantsAccess();
        $subscriptionIds = static fn (Workspace $record): array => $record->subscriptions
            ->whereIn('type', [SubscriptionType::Default->value, SubscriptionType::Managed->value])
            ->pluck('stripe_id')
            ->all();

        return [
            TextEntry::make('subscription_payment_history')
                ->label(__('cloud::admin.workspace_billing.payment_history'))
                ->state(static fn (Workspace $record, SubscriptionPayment $payments): string => $payments->paidIds()->whereIn('stripe_id', $subscriptionIds($record))->exists()
                    ? __('cloud::admin.workspace_billing.payment_recorded')
                    : __('cloud::admin.workspace_billing.no_payment'))
                ->visible(static fn (Workspace $record): bool => $subscriptionIds($record) !== []),
            TextEntry::make('premium_ai')
                ->label(__('cloud::admin.workspace_billing.premium_ai'))
                ->state(static fn (Workspace $record, Entitlements $limits): string => $limits->hasPremiumAi($record) ? __('cloud::admin.workspace_billing.yes') : __('cloud::admin.workspace_billing.no'))
                ->visible($active),
            TextEntry::make('credit_allowance')
                ->label(__('cloud::admin.workspace_billing.credit_allowance'))
                ->state(static fn (Workspace $record, Entitlements $limits): string => number_format($limits->creditAllowance($record)))
                ->visible($active),
            TextEntry::make('mailbox_limit')
                ->label(__('cloud::admin.workspace_billing.mailbox_limit'))
                ->state(static fn (Workspace $record, Entitlements $limits): int|string => $limits->mailboxLimit($record) ?? Lang::string('cloud::admin.workspace_billing.unlimited'))
                ->visible($active),
        ];
    }

    public function boot(Panel $panel): void
    {
        $panel->viteTheme(self::THEME);
    }

    /**
     * @return list<Action>
     */
    private static function trialAndPlanActions(): array
    {
        return [
            ExtendTrial::action(),
            EndTrial::action(),
            ManagedPlan::startAction(),
            ManagedPlan::withdrawAction(),
        ];
    }
}
