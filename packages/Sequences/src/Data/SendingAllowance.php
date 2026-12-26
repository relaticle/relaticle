<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Data;

use Illuminate\Support\Facades\Config;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\Sequences\Delivery\SequenceMail;

final readonly class SendingAllowance
{
    private function __construct(public int $hourly, public int $daily) {}

    // Too small a typed limit leaves nothing for sequences.
    public function isEmpty(): bool
    {
        return $this->hourly === 0 || $this->daily === 0;
    }

    // A limit the mailbox owner typed in is a total for all email, so a quarter of it, and at least one email, stays free for people.
    public static function of(ConnectedAccount $mailbox): self
    {
        $share = static fn (?int $typed, int $default): int => $typed === null ? $default : max(0, min(intdiv($typed * 3, 4), $typed - 1));

        return new self(
            min(intdiv(60, SequenceMail::GAP_MINUTES), $share($mailbox->hourly_send_limit, Config::integer('email-integration.outbox.defaults.hourly_send_limit'))),
            min(SequenceMail::DAILY_LIMIT, $share($mailbox->daily_send_limit, Config::integer('email-integration.outbox.defaults.daily_send_limit'))),
        );
    }
}
