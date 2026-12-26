<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Services;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Relaticle\EmailIntegration\Data\InboundState;
use Relaticle\EmailIntegration\Exceptions\InboundGapChanged;
use Relaticle\EmailIntegration\Models\ConnectedAccount;

final readonly class InboundCoverage
{
    public const string INACTIVE = 'inactive';

    public const string INBOUND_OFF = 'inbound_off';

    public const string IMPORTING = 'importing';

    public const string FAILED_ITEMS = 'failed_items';

    public const string SKIPPED_ITEMS = 'skipped_items';

    public const string HISTORY_EXPIRED = 'history_expired';

    public const string UNRESOLVED_ITEMS = 'unresolved_items';

    public const string INBOUND_WAS_OFF = 'inbound_was_off';

    private const int MAX_ITEMS = 200;

    // Longer than the day a store job keeps retrying, so a batch still finds what it left out when it settles.
    private const int LEFT_OUT_DAYS = 2;

    public static function state(ConnectedAccount $account): InboundState
    {
        $gap = match (true) {
            ! $account->isActive() => self::INACTIVE,
            ! $account->sync_inbox => self::INBOUND_OFF,
            self::importing($account) => self::IMPORTING,
            default => $account->inbound_gap_reason,
        };

        return new InboundState($gap, $gap === $account->inbound_gap_reason ? $account->inbound_gap_at : null, $account->inbound_covered_at, self::seen($account));
    }

    public static function advance(ConnectedAccount $account, CarbonInterface $fetchedAt): void
    {
        if (self::importing($account)) {
            return;
        }

        ConnectedAccount::query()->whereKey($account->getKey())
            ->where(static fn (Builder $query): Builder => $query->whereNull('inbound_covered_at')->orWhere('inbound_covered_at', '<', $fetchedAt))
            ->update(['inbound_covered_at' => $fetchedAt]);
    }

    /** @param  list<string>  $itemIds */
    public static function gap(ConnectedAccount $account, string $reason, array $itemIds = []): void
    {
        self::locked($account, static function (ConnectedAccount $row) use ($reason, $itemIds): void {
            $new = array_values(array_diff($itemIds, $row->inbound_checked_items ?? []));
            if ($itemIds !== [] && $new === []) {
                return;
            }
            $items = array_values(array_unique([...($row->inbound_gap_items ?? []), ...$new]));
            $current = $row->inbound_gap_reason;
            if (count($items) > self::MAX_ITEMS) {
                $items = array_slice($items, -self::MAX_ITEMS);
                $reason = $reason === self::FAILED_ITEMS ? self::SKIPPED_ITEMS : $reason;
            }
            $row->update([
                'inbound_gap_reason' => $reason === self::FAILED_ITEMS && $current !== null ? $current : $reason,
                'inbound_gap_at' => $row->inbound_gap_at ?? now(),
                'inbound_gap_items' => $items === [] ? null : $items,
            ]);
        });
    }

    public static function stored(ConnectedAccount $account, string $itemId): void
    {
        if (! in_array($itemId, $account->inbound_gap_items ?? [], true)) {
            return;
        }

        self::locked($account, static function (ConnectedAccount $row) use ($itemId): void {
            $items = array_values(array_diff($row->inbound_gap_items ?? [], [$itemId]));
            $closed = $items === [] && $row->inbound_gap_reason === self::FAILED_ITEMS;
            $row->update([
                'inbound_gap_items' => $items === [] ? null : $items,
                ...($closed ? ['inbound_gap_reason' => null, 'inbound_gap_at' => null] : []),
            ]);
        });
    }

    public static function leftOut(ConnectedAccount $account, string $itemId): void
    {
        Cache::put(self::leftOutKey($account, $itemId), true, now()->addDays(self::LEFT_OUT_DAYS));
        self::stored($account, $itemId);
    }

    // The mailbox had been syncing and its import starts over: mail from the abandoned period needs the owner's check.
    public static function restarted(ConnectedAccount $account): void
    {
        self::gap($account, self::HISTORY_EXPIRED);
    }

    /** @param  list<string>  $itemIds */
    public static function acknowledged(ConnectedAccount $account, array $itemIds): bool
    {
        $open = array_values(array_diff($itemIds, $account->inbound_checked_items ?? []));

        return ! in_array(null, Cache::many(array_map(static fn (string $itemId): string => self::leftOutKey($account, $itemId), $open)), true);
    }

    /** @throws InboundGapChanged when the stored gap is not the one the owner was shown */
    public static function confirm(ConnectedAccount $account, string $userId, string $seen): void
    {
        self::locked($account, static function (ConnectedAccount $row) use ($userId, $seen): void {
            throw_unless(self::state($row)->gap === $row->inbound_gap_reason && hash_equals(self::seen($row), $seen), InboundGapChanged::class);
            $checked = array_values(array_unique([...($row->inbound_checked_items ?? []), ...($row->inbound_gap_items ?? [])]));
            $row->update([
                'inbound_gap_reason' => null, 'inbound_gap_at' => null, 'inbound_gap_items' => null,
                'inbound_checked_by' => $userId, 'inbound_checked_at' => now(),
                'inbound_checked_items' => $checked === [] ? null : array_slice($checked, -self::MAX_ITEMS),
            ]);
        });
    }

    // The first page of a history import already sets the cursor, long before the backlog is stored.
    private static function importing(ConnectedAccount $account): bool
    {
        return $account->sync_cursor === null || $account->isEmailHistoryImportRunning();
    }

    private static function leftOutKey(ConnectedAccount $account, string $itemId): string
    {
        return "inbound-left-out:{$account->getKey()}:".hash('xxh3', $itemId);
    }

    private static function seen(ConnectedAccount $account): string
    {
        $items = $account->inbound_gap_items ?? [];
        sort($items);

        return hash('sha256', json_encode([$account->inbound_gap_reason, $items], JSON_THROW_ON_ERROR));
    }

    /** @param  callable(ConnectedAccount): void  $change */
    private static function locked(ConnectedAccount $account, callable $change): void
    {
        DB::transaction(static function () use ($account, $change): void {
            $row = ConnectedAccount::query()->whereKey($account->getKey())->lockForUpdate()->first();
            if ($row instanceof ConnectedAccount) {
                $change($row);
                $account->setRawAttributes($row->getAttributes(), sync: true);
            }
        });
    }
}
