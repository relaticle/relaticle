<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Admin\Filament\Widgets\Overview;

use App\Enums\BillingStatus;
use App\Enums\Plan;
use App\Models\Workspace;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Database\Eloquent\Builder;
use Relaticle\Chat\Enums\AiCreditType;
use Relaticle\Chat\Models\AiCreditTransaction;
use Relaticle\Cloud\Admin\Filament\Resources\AiCreditTransactions\AiCreditTransactionResource;
use Relaticle\Cloud\Admin\Metrics\OverviewCache;
use Relaticle\EmailIntegration\EmailIntegrationServiceProvider;
use Relaticle\SystemAdmin\Filament\Resources\WorkspaceResource;
use Relaticle\SystemAdmin\Filament\Support\HelpLabel;
use Relaticle\SystemAdmin\Filament\Support\ViewerTime;
use Relaticle\SystemAdmin\Metrics\Scopes\CustomerWorkspace;

final class PlanStats extends StatsOverviewWidget
{
    protected static ?int $sort = 2;

    protected ?string $heading = 'Who is on which plan?';

    protected ?string $pollingInterval = null;

    public static function canView(): bool
    {
        return BillingStatus::billingEnabled();
    }

    /**
     * @return array<Stat>
     */
    protected function getStats(): array
    {
        $cache = new OverviewCache;
        $customers = (int) $cache->remember('plans.customers', fn (): int => $this->customers()->count());
        $current = $cache->remember('plans.current', fn (): array => [
            'all' => $this->countByPlan($this->customers()->withHostedAccess()),
            'trialing' => $this->countByPlan($this->customers()->withHostedAccess()->withDisplayedBillingStatus(BillingStatus::Trialing)),
        ]);

        return [
            $this->plan($current, Plan::Pro, $customers, 'Customer workspaces with Cloud Pro access, including trials and manual grants.'),
            $this->plan($current, Plan::Scale, $customers, 'Customer workspaces with Cloud Scale access, the plan with more credits, more mailboxes and '.Plan::Scale->throughputMultiplier().'x API throughput.'),
            $this->plan($current, Plan::Enterprise, $customers, 'Customer workspaces with Enterprise access, started by hand from the workspace list and invoiced outside self-serve checkout.'),
            $this->packs($cache),
            ...(EmailIntegrationServiceProvider::enabled() ? [$this->mailboxCap($cache)] : []),
        ];
    }

    /** @param array{all: array<string, int>, trialing: array<string, int>} $current */
    private function plan(array $current, Plan $plan, int $customers, string $help): Stat
    {
        $count = $current['all'][$plan->value] ?? 0;
        $trials = $current['trialing'][$plan->value] ?? 0;
        $share = $customers === 0 ? 0 : (int) round($count / $customers * 100);
        $description = "{$share}% of {$customers} customer workspaces";
        if ($trials > 0) {
            $description .= ' · '.number_format($trials).' on trial';
        }

        return Stat::make(HelpLabel::make($plan->marketingLabel(), $help), number_format($count))
            ->description($count === 0 ? 'No customer workspaces yet' : $description)
            ->color($count === 0 ? 'gray' : $plan->getColor())
            ->url(WorkspaceResource::getUrl('index', ['filters' => [
                'internal' => ['value' => '0'],
                'plan' => ['value' => $plan->value],
            ]]));
    }

    private function packs(OverviewCache $cache): Stat
    {
        $monthStart = now()->startOfMonth()->toDateString();
        $zone = ViewerTime::timezone();
        $purchases = fn (): Builder => AiCreditTransaction::query()
            ->where('type', AiCreditType::Purchase->value)
            ->where('created_at', '>=', ViewerTime::startOfDayUtc($monthStart))
            ->whereIn('workspace_id', $this->customers()->select('id'));
        $packs = (int) $cache->remember("plans.packs.{$zone}.{$monthStart}", fn (): int => $purchases()->count());
        $credits = (int) $cache->remember("plans.pack_credits.{$zone}.{$monthStart}", fn (): int => (int) $purchases()->sum('credits_charged'));

        return Stat::make(HelpLabel::make('Credit packs this month', 'Credit packs customers bought since the first of the month, on your calendar. A pack is the expansion path on every plan: a workspace that keeps buying them is a Scale or Enterprise prospect.'), number_format($packs))
            ->description($packs === 0 ? 'No packs bought this month' : number_format($credits).' credits bought')
            ->color($packs === 0 ? 'gray' : 'success')
            ->url(AiCreditTransactionResource::getUrl('index', ['filters' => [
                'type' => ['value' => AiCreditType::Purchase->value],
                'date_range' => ['from' => $monthStart],
            ]]));
    }

    private function mailboxCap(OverviewCache $cache): Stat
    {
        $capped = (int) $cache->remember('plans.mailbox_cap', fn (): int => $this->customers()
            ->atMailboxCap()
            ->count());
        $pro = Plan::Pro->connectedMailboxes();
        $scale = Plan::Scale->connectedMailboxes();

        $trial = Plan::trialConnectedMailboxes();

        return Stat::make(HelpLabel::make('At the mailbox cap', "Customer workspaces on Cloud Pro, Cloud Scale or the trial that have connected every mailbox they may ({$pro} on Pro, {$scale} on Scale, {$trial} during the trial). They cannot connect another one without upgrading. A mailbox that needs sign-in still counts. A disconnected one does not."), number_format($capped))
            ->description($capped === 0 ? 'Nobody is blocked by the cap' : 'Blocked from connecting another mailbox')
            ->color($capped === 0 ? 'gray' : 'warning')
            ->url(WorkspaceResource::getUrl('index', ['filters' => [
                'internal' => ['value' => '0'],
                'at_mailbox_cap' => ['isActive' => true],
            ]]));
    }

    /**
     * @param  Builder<Workspace>  $workspaces
     * @return array<string, int>
     */
    private function countByPlan(Builder $workspaces): array
    {
        return $workspaces->toBase()
            ->selectRaw('plan, count(*) as total')
            ->groupBy('plan')
            ->pluck('total', 'plan')
            ->all();
    }

    /**
     * @return Builder<Workspace>
     */
    private function customers(): Builder
    {
        return Workspace::query()->withGlobalScope(CustomerWorkspace::class, new CustomerWorkspace);
    }
}
