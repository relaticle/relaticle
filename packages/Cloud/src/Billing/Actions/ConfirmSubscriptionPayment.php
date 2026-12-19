<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Billing\Actions;

use App\Enums\BillingStatus;
use App\Models\Workspace;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Relaticle\Chat\Models\AiCreditBalance;
use Relaticle\Chat\Services\CreditService;
use Relaticle\Cloud\Billing\SubscriptionPayment;

final readonly class ConfirmSubscriptionPayment
{
    public function __construct(private SubscriptionPayment $payments, private CreditService $credits) {}

    /** @param array<string, mixed> $invoice */
    public function execute(array $invoice, bool $reconciling = false): void
    {
        $timestamp = $this->payments->paidTimestamp($invoice);
        $subscriptionId = $invoice['parent']['subscription_details']['subscription'] ?? null;
        $customer = $invoice['customer'] ?? null;
        $invoiceId = $invoice['id'] ?? null;
        if ($timestamp === null || ! is_string($invoiceId) || ! is_string($customer) || ! is_string($subscriptionId)
            || ($invoice['parent']['type'] ?? null) !== 'subscription_details') {
            return;
        }

        $workspace = Workspace::query()->where('stripe_id', $customer)->first();
        if (! $workspace instanceof Workspace || ! $this->payments->subscriptionBelongsTo($workspace, $subscriptionId)
            || ! $this->payments->paidThroughStripe($invoice)) {
            return;
        }

        DB::transaction(function () use ($workspace, $subscriptionId, $invoiceId, $timestamp, $reconciling): void {
            $locked = Workspace::query()->whereKey($workspace->getKey())->lockForUpdate()->firstOrFail();
            if ($locked->stripe_id !== $workspace->stripe_id) {
                return;
            }

            $first = DB::table('paid_subscriptions')->insertOrIgnore([
                'stripe_id' => $subscriptionId, 'invoice_id' => $invoiceId, 'paid_at' => Date::createFromTimestampUTC($timestamp),
            ]);

            if (! $first || $locked->billingStatus() !== BillingStatus::Subscribed || $locked->subscription()?->stripe_id !== $subscriptionId
                || $locked->plan->isManaged()) {
                return;
            }

            if ($reconciling) {
                $balance = AiCreditBalance::query()->where('workspace_id', $locked->getKey())->lockForUpdate()->first();
                if ($balance instanceof AiCreditBalance && $balance->receivedAllowance($locked->plan->credits())) {
                    return;
                }
            }

            $this->credits->resetPeriod($locked);
        });
    }
}
