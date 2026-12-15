<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Billing;

use App\Enums\SubscriptionType;
use App\Models\Workspace;
use Laravel\Cashier\Cashier;
use Laravel\Cashier\Subscription;

final readonly class SubscriptionPayment
{
    public function subscriptionBelongsTo(Workspace $workspace, string $subscriptionId): bool
    {
        $subscription = Subscription::query()->where('stripe_id', $subscriptionId)->first();

        if ($subscription instanceof Subscription) {
            return $subscription->owner()->first()?->is($workspace) === true
                && SubscriptionType::tryFrom($subscription->type) !== null;
        }

        $stripeSubscription = Cashier::stripe()->subscriptions->retrieve($subscriptionId);
        $workspaceId = $stripeSubscription->metadata->workspace_id ?? null;

        return $stripeSubscription->id === $subscriptionId
            && $stripeSubscription->customer === $workspace->stripe_id
            && SubscriptionType::tryFrom($stripeSubscription->metadata->type ?? $stripeSubscription->metadata->name ?? 'default') !== null
            && ($workspaceId === null || $workspaceId === (string) $workspace->getKey());
    }

    /** @param array<string, mixed> $invoice */
    public function paidTimestamp(array $invoice): ?int
    {
        $timestamp = $invoice['status_transitions']['paid_at'] ?? null;

        if (($invoice['status'] ?? null) !== 'paid' || ! is_int($invoice['amount_paid'] ?? null) || $invoice['amount_paid'] <= 0
            || ! in_array($invoice['billing_reason'] ?? null, ['subscription_create', 'subscription_cycle', 'subscription_update', 'subscription_threshold'], true)) {
            return null;
        }

        return is_int($timestamp) && $timestamp > 0 ? $timestamp : null;
    }

    /** @param array<string, mixed> $invoice */
    public function paidThroughStripe(array $invoice): bool
    {
        if (($invoice['paid_out_of_band'] ?? false) === true) {
            return false;
        }

        if (! array_key_exists('amount_paid_off_stripe', $invoice)) {
            $invoice = Cashier::stripe()->invoices->retrieve($invoice['id'], [
                'expand' => ['amount_paid_off_stripe'],
            ])->toArray();
        }

        return ($invoice['amount_paid_off_stripe'] ?? null) === 0;
    }

    /** @return iterable<array<string, mixed>> */
    public function history(string $customer, string $subscriptionId): iterable
    {
        $invoices = Cashier::stripe()->invoices->all([
            'customer' => $customer,
            'subscription' => $subscriptionId,
            'status' => 'paid',
            'limit' => 100,
            'expand' => ['data.amount_paid_off_stripe'],
        ]);

        foreach ($invoices->autoPagingIterator() as $invoice) {
            $data = $invoice->toArray();
            if ($invoice->customer === $customer && ($data['parent']['type'] ?? null) === 'subscription_details'
                && ($data['parent']['subscription_details']['subscription'] ?? null) === $subscriptionId
                && $this->paidTimestamp($data) !== null && $this->paidThroughStripe($data)) {
                yield $data;
            }
        }
    }
}
