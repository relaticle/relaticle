<?php

declare(strict_types=1);

namespace Relaticle\Chat\Commands;

use App\Contracts\Entitlements;
use App\Models\Workspace;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\Builder;
use Relaticle\Chat\Enums\AiCreditType;
use Relaticle\Chat\Enums\RefundCause;
use Relaticle\Chat\Models\AiCreditTransaction;
use Relaticle\Chat\Services\CreditService;

/**
 * Refund credit reservations whose turn died between reserve and settle
 * (worker crash, deploy kill, lost job). The refund uses the turn's RESOLUTION
 * key, so if the original job somehow settles later the unique
 * (workspace_id, idempotency_key) index makes that settle a silent no-op, so refund
 * and settle can never both apply.
 */
#[Description('Refund credit reservations that were never settled or refunded')]
#[Signature('chat:release-orphaned-reservations {--age=30 : Minimum reservation age in minutes before it is considered orphaned}')]
final class ReleaseOrphanedReservationsCommand extends Command
{
    private const int AUTOFILL_AGE_MINUTES = 24 * 60;

    public function handle(CreditService $creditService, Entitlements $entitlements): int
    {
        $age = max(5, (int) $this->option('age'));
        $orphans = $this->orphanedReservations($age);

        $refunded = 0;

        foreach ($orphans as $orphan) {
            $workspace = Workspace::query()->find($orphan->workspace_id);

            if ($workspace === null) {
                continue;
            }

            if (! $entitlements->metersCredits($workspace)) {
                continue;
            }

            $this->info("Refunding orphaned reservation `{$orphan->idempotency_key}` for workspace `{$orphan->workspace_id}`...");

            $creditService->refundReservation(
                workspace: $workspace,
                cause: RefundCause::Orphaned,
                credits: $orphan->credits_charged,
                resolutionKey: str_replace('reserve-', 'resolve-', (string) $orphan->idempotency_key),
                conversationId: $orphan->conversation_id === null ? null : (string) $orphan->conversation_id,
            );

            $refunded++;
        }

        $this->comment("Refunded {$refunded} orphaned reservations.");

        return self::SUCCESS;
    }

    /**
     * @return Collection<int, AiCreditTransaction>
     */
    private function orphanedReservations(int $age): Collection
    {
        $autofillAge = max($age, self::AUTOFILL_AGE_MINUTES);

        return AiCreditTransaction::query()
            ->where('type', AiCreditType::Reservation->value)
            ->where('idempotency_key', 'like', 'reserve-%')
            ->where(function (EloquentBuilder $query) use ($age, $autofillAge): void {
                $query->where(function (EloquentBuilder $chat) use ($age): void {
                    $chat->whereNot('idempotency_key', 'like', 'reserve-autofill-%')
                        ->where('created_at', '<', now()->subMinutes($age));
                })->orWhere(function (EloquentBuilder $autofill) use ($autofillAge): void {
                    $autofill->where('idempotency_key', 'like', 'reserve-autofill-%')
                        ->where('created_at', '<', now()->subMinutes($autofillAge))
                        ->whereNotExists(function (Builder $active): void {
                            $active->selectRaw('1')
                                ->from('enrichments as active_enrichment')
                                ->whereColumn('active_enrichment.workspace_id', 'ai_credit_transactions.workspace_id')
                                ->whereRaw("active_enrichment.id = split_part(ai_credit_transactions.idempotency_key, '-', 3)")
                                ->whereRaw("active_enrichment.attempt::text = split_part(ai_credit_transactions.idempotency_key, '-', 4)")
                                ->whereIn('active_enrichment.status', ['queued', 'running']);
                        });
                });
            })
            ->whereNotExists(function (Builder $query): void {
                $query->selectRaw('1')
                    ->from('ai_credit_transactions as resolved')
                    ->whereColumn('resolved.workspace_id', 'ai_credit_transactions.workspace_id')
                    ->whereRaw("resolved.idempotency_key = replace(ai_credit_transactions.idempotency_key, 'reserve-', 'resolve-')");
            })
            ->oldest()
            ->limit(500)
            ->get();
    }
}
