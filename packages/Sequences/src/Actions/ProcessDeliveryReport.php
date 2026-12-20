<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Actions;

use App\Models\Workspace;
use Closure;
use Relaticle\EmailIntegration\Enums\EmailDirection;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\Sequences\Exceptions\AddressSetChanged;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Models\RunMessage;
use Relaticle\Sequences\Models\SequenceSignal;
use Relaticle\Sequences\Models\SequenceSuppression;

final readonly class ProcessDeliveryReport
{
    // RFC 3463 statuses that say the address itself is dead: bad mailbox, bad domain, bad syntax, moved, null MX.
    // Any other permanent failure (policy, authentication, quota, size) says nothing about the address.
    /** @var list<string> */
    private const array ADDRESS_FAILURES = ['5.1.1', '5.1.2', '5.1.3', '5.1.6', '5.1.10'];

    public function __construct(private SuppressAddress $suppress, private LockAddress $address, private CancelRunMail $cancel, private LockAddressRuns $runs) {}

    public function execute(Workspace $workspace, SequenceSignal $signal): void
    {
        $data = $signal->data;
        // Ended runs are included: the report for the last email of a run arrives after the run has finished.
        $linked = Enrollment::query()->where('created_at', '<=', $signal->occurred_at)
            ->whereIn('run_id', RunMessage::query()->select('run_id')->whereIn('email_id', Email::query()->select('id')
                ->where('workspace_id', $workspace->id)->where('connected_account_id', $data['account_id'])
                ->where('thread_id', $data['thread_id'])->where('direction', EmailDirection::OUTBOUND)));
        $addresses = (clone $linked)->whereNotNull('address')->distinct()->pluck('address')->all();
        sort($addresses);

        $this->locked($workspace->id, $addresses, function () use ($linked, $addresses, $workspace, $signal): void {
            $this->runs->execute($workspace->id, $addresses, runs: false);
            $rows = $linked->orderBy('id')->lockForUpdate()->get();
            // A run linked since the keys were taken has its row locked before its key, so the signal starts over.
            throw_if($rows->pluck('address')->filter()->diff($addresses)->isNotEmpty(), AddressSetChanged::class);
            foreach ($rows as $row) {
                $this->apply($workspace, $signal, $row);
            }
        });
    }

    /** @param  list<string>  $addresses  sorted, so two reports take their keys in one order */
    private function locked(string $workspaceId, array $addresses, Closure $callback): void
    {
        $address = array_shift($addresses);
        $address === null
            ? $callback()
            : $this->address->execute($workspaceId, $address, fn () => $this->locked($workspaceId, $addresses, $callback));
    }

    private function apply(Workspace $workspace, SequenceSignal $signal, Enrollment $row): void
    {
        $run = $row->run()->lockForUpdate()->first();
        $key = "signal:$signal->id";
        if (! $run || $run->events()->where('event_key', $key)->exists()) {
            return;
        }

        [$verdict, $status] = $this->verdict($signal->data['recipients'] ?? [], (string) $row->address);
        if ($verdict === null || ($row->ended_at !== null && $verdict !== 'bounced')) {
            return;
        }
        $step = $run->step_id;
        if ($verdict === 'bounced') {
            $this->suppress->execute($workspace, (string) $row->address, SequenceSuppression::BOUNCED, $key);
        } elseif ($verdict === 'match') {
            $this->cancel->execute($run);
            $run->suspend("match:$signal->id");
        }
        $run->events()->create([
            'workspace_id' => $workspace->id, 'step_id' => $step, 'event_key' => $key, 'source' => $signal->source,
            'reason' => $verdict, 'detail' => $verdict === 'match' ? 'report' : $status, 'occurred_at' => now(),
        ]);
    }

    // Only an RFC 3464 status that names the enrolled address decides: a failed address is permanent, class 4 or
    // action delayed is temporary, a success report is nothing, and anything else asks the owner.
    /**
     * @param  list<array{recipient: string, action: string, status: string}>  $recipients
     * @return array{'bounced'|'delivery_delayed'|'match'|null, ?string}
     */
    private function verdict(array $recipients, string $address): array
    {
        $named = array_values(array_filter($recipients, static fn (array $recipient): bool => $recipient['recipient'] === $address));
        if ($named === []) {
            return ['match', null];
        }
        $kinds = array_unique(array_map(static fn (array $recipient): string => match (true) {
            $recipient['action'] === 'failed' && in_array($recipient['status'], self::ADDRESS_FAILURES, true) => 'bounced',
            $recipient['action'] === 'delayed' && str_starts_with($recipient['status'], '4.'), $recipient['action'] === 'failed' && str_starts_with($recipient['status'], '4.') => 'delivery_delayed',
            in_array($recipient['action'], ['delivered', 'relayed', 'expanded'], true) && str_starts_with($recipient['status'], '2.') => 'delivered',
            default => 'match',
        }, $named));
        if (count($kinds) !== 1) {
            return ['match', null];
        }

        return $kinds[0] === 'delivered' ? [null, null] : [$kinds[0], $kinds[0] === 'match' ? null : $named[0]['status']];
    }
}
