<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Docs\Facts;

use App\Enums\Plan;
use App\Features\EmailIntegration;
use App\Models\Workspace;
use Illuminate\Support\Arr;
use Illuminate\Support\Number;
use Laravel\Pennant\Feature;
use Relaticle\Cloud\Billing\Queries\InactiveTrialWorkspacesQuery;
use Relaticle\Documentation\Facts\DocFacts;

final readonly class CloudFacts
{
    public static function register(DocFacts $facts): void
    {
        $facts->define('api.limits', self::apiLimits(...));
        $facts->define('plans.table', self::plans(...));
        $facts->define('credits.table', self::credits(...));
        $facts->define('trial.days', fn (): string => (string) Number::format(Workspace::PRO_TRIAL_DAYS));
        $facts->define('trial.extension_days', fn (): string => (string) Number::format(Workspace::TRIAL_EXTENSION_DAYS));
        $facts->define('trial.credits', fn (): string => (string) Number::format(Plan::trialCredits()));
        $facts->define('trial.mailboxes', fn (): string => (string) Number::format(Plan::trialConnectedMailboxes()));
        $facts->define('trial.keep_days', fn (): string => (string) Number::format(InactiveTrialWorkspacesQuery::KEEP_DAYS));
    }

    private static function apiLimits(): string
    {
        return DocFacts::table(
            [__('cloud::docs.facts.plan'), __('cloud::docs.facts.workspace_requests'), __('cloud::docs.facts.token_reads'), __('cloud::docs.facts.token_writes')],
            array_map(fn (Plan $plan): array => [
                $plan->marketingLabel(),
                ...array_map(
                    fn (int $limit): string => $plan->isManaged() ? __('cloud::billing.allowance.agreed') : (string) Number::format($limit),
                    array_values($plan->apiLimits()),
                ),
            ], self::soldPlans()),
        );
    }

    private static function plans(): string
    {
        $columns = Feature::for(null)->active(EmailIntegration::class) ? [] : ['mailboxes'];

        return DocFacts::table(
            array_values(Arr::except([
                'plan' => __('cloud::docs.facts.plan'),
                'monthly' => __('cloud::docs.facts.billed_monthly'),
                'yearly' => __('cloud::docs.facts.billed_yearly'),
                'credits' => __('cloud::docs.facts.credits'),
                'mailboxes' => __('cloud::docs.facts.mailboxes'),
                'throughput' => __('cloud::docs.facts.throughput'),
            ], $columns)),
            array_map(fn (Plan $plan): array => array_values(Arr::except(self::planRow($plan), $columns)), self::soldPlans()),
        );
    }

    /** @return array{plan: string, monthly: string, yearly: string, credits: string, mailboxes: string, throughput: string} */
    private static function planRow(Plan $plan): array
    {
        $agreed = __('cloud::billing.allowance.agreed');

        if ($plan->isManaged()) {
            return [
                'plan' => $plan->marketingLabel(),
                'monthly' => __('cloud::docs.facts.yearly_only'),
                'yearly' => __('cloud::docs.facts.from_a_year', ['price' => self::price((int) $plan->defaultYearlyPrice())]),
                'credits' => $agreed,
                'mailboxes' => $agreed,
                'throughput' => $agreed,
            ];
        }

        $mailboxes = $plan->connectedMailboxes();
        $throughput = $plan->throughputMultiplier();

        return [
            'plan' => $plan->marketingLabel(),
            'monthly' => __('cloud::docs.facts.a_month', ['price' => self::price((int) $plan->monthlyPrice())]),
            'yearly' => __('cloud::docs.facts.a_year', [
                'price' => self::price((int) $plan->yearlyPrice()),
                'per_month' => self::price((int) $plan->yearlyPricePerMonth()),
            ]),
            'credits' => (string) Number::format($plan->credits()),
            'mailboxes' => $mailboxes === null ? __('cloud::docs.facts.unlimited') : (string) Number::format($mailboxes),
            'throughput' => $throughput === 1
                ? __('cloud::docs.facts.standard_throughput')
                : __('cloud::docs.facts.multiplied_throughput', ['multiplier' => $throughput]),
        ];
    }

    private static function credits(): string
    {
        $agreed = __('cloud::billing.allowance.agreed');
        $rows = [];

        foreach (self::soldPlans() as $plan) {
            $rows[] = $plan->isManaged()
                ? [$plan->marketingLabel(), $agreed, $agreed]
                : [$plan->marketingLabel(), (string) Number::format($plan->credits()), (string) Number::format($plan->rateLimit())];

            if ($plan === Plan::Pro) {
                $rows[] = [
                    __('cloud::docs.facts.trial', ['plan' => $plan->marketingLabel()]),
                    (string) Number::format(Plan::trialCredits()),
                    (string) Number::format($plan->rateLimit()),
                ];
            }
        }

        return DocFacts::table([__('cloud::docs.facts.plan'), __('cloud::docs.facts.credits'), __('cloud::docs.facts.messages')], $rows);
    }

    /** @return list<Plan> */
    private static function soldPlans(): array
    {
        return array_values(array_filter(Plan::cases(), fn (Plan $plan): bool => $plan->isSelfServe() || $plan->isManaged()));
    }

    private static function price(int $amount): string
    {
        return '$'.Number::format($amount);
    }
}
