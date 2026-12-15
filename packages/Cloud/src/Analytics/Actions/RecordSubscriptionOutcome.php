<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Analytics\Actions;

use App\Models\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Relaticle\Cloud\Analytics\Models\Acquisition;
use Relaticle\Cloud\Billing\SubscriptionPayment;

final readonly class RecordSubscriptionOutcome
{
    public function __construct(private SubscriptionPayment $payments) {}

    /** @param array<string, mixed> $payload */
    public function execute(array $payload): void
    {
        $invoice = $payload['data']['object'] ?? [];
        $paid = ($payload['type'] ?? null) === 'invoice.paid';
        $timestamp = $paid ? $this->payments->paidTimestamp($invoice) : $this->failureTimestamp($payload);
        $invoiceId = $invoice['id'] ?? null;
        $customer = $invoice['customer'] ?? null;
        $subscriptionId = $invoice['parent']['subscription_details']['subscription'] ?? null;

        if ($timestamp === null || ! is_string($invoiceId) || ! is_string($customer) || ! is_string($subscriptionId)
            || ($invoice['parent']['type'] ?? null) !== 'subscription_details') {
            return;
        }

        $workspace = Workspace::query()->where('stripe_id', $customer)->first();

        if (! $workspace instanceof Workspace || ! Acquisition::query()->where('workspace_id', $workspace->getKey())->exists()) {
            return;
        }

        $confirmed = $paid && DB::table('paid_subscriptions')->where('stripe_id', $subscriptionId)->where('invoice_id', $invoiceId)->exists();
        if (! $confirmed && (! $this->payments->subscriptionBelongsTo($workspace, $subscriptionId) || ($paid && ! $this->payments->paidThroughStripe($invoice)))) {
            return;
        }

        if (! $paid) {
            $this->verifyPriorPayment($workspace, $subscriptionId, $timestamp);
        }

        $this->record($workspace, $paid, $invoiceId, Date::createFromTimestampUTC($timestamp));
    }

    /** @param array<string, mixed> $payload */
    private function failureTimestamp(array $payload): ?int
    {
        $invoice = $payload['data']['object'] ?? [];
        $timestamp = $payload['created'] ?? null;

        if (($payload['type'] ?? null) !== 'invoice.payment_failed' || ($invoice['billing_reason'] ?? null) !== 'subscription_cycle'
            || ($invoice['attempt_count'] ?? null) !== 1) {
            return null;
        }

        return is_int($timestamp) && $timestamp > 0 ? $timestamp : null;
    }

    private function verifyPriorPayment(Workspace $workspace, string $subscriptionId, int $failedAt): void
    {
        $acquisition = Acquisition::query()->where('workspace_id', $workspace->getKey())->first();

        if (! $acquisition instanceof Acquisition || ($acquisition->first_paid_at !== null && $acquisition->first_paid_at->getTimestamp() <= $failedAt)) {
            return;
        }

        $earliest = null;

        foreach ($this->payments->history((string) $workspace->stripe_id, $subscriptionId) as $data) {
            $paidAt = $data['status_transitions']['paid_at'];

            if ($paidAt >= $acquisition->captured_at->getTimestamp() && $paidAt <= $failedAt
                && ($earliest === null || [$paidAt, $data['id']] < [$earliest['at'], $earliest['id']])) {
                $earliest = ['at' => $paidAt, 'id' => $data['id']];
            }
        }

        if ($earliest !== null) {
            $this->record($workspace, true, $earliest['id'], Date::createFromTimestampUTC($earliest['at']));
        }
    }

    private function record(Workspace $workspace, bool $paid, string $invoiceId, CarbonImmutable $occurredAt): void
    {
        $column = $paid ? 'first_paid' : 'first_renewal_failed';

        Acquisition::query()
            ->where('workspace_id', $workspace->getKey())
            ->where('captured_at', '<=', $occurredAt)
            ->unless($paid, fn (Builder $query): Builder => $query->where('first_paid_at', '<=', $occurredAt))
            ->where(function (Builder $query) use ($column, $occurredAt, $invoiceId): void {
                $query->whereNull("{$column}_at")
                    ->orWhere("{$column}_at", '>', $occurredAt)
                    ->orWhere(function (Builder $query) use ($column, $occurredAt, $invoiceId): void {
                        $query->where("{$column}_at", $occurredAt)->where("{$column}_invoice_id", '>', $invoiceId);
                    });
            })
            ->update(["{$column}_at" => $occurredAt, "{$column}_invoice_id" => $invoiceId]);
    }
}
