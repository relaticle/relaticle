<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Actions;

use App\Models\Scopes\WorkspaceScope;
use App\Models\User;
use App\Models\Workspace;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\Sequences\Data\AutomationHold;
use Relaticle\Sequences\Data\ReplyDetection;
use Relaticle\Sequences\Data\SendingAllowance;
use Relaticle\Sequences\Exceptions\DeliveryWaiting;
use Relaticle\Sequences\Exceptions\ExecutionRefused;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Queries\DeliveryQuery;
use Relaticle\Sequences\Queries\PlanTermsQuery;

final readonly class CheckDelivery
{
    public function __construct(private CheckExecution $execution, private DeliveryQuery $delivery, private PlanTermsQuery $terms) {}

    /**
     * @throws ExecutionRefused when the owner has to act
     * @throws DeliveryWaiting when the step clears by itself
     */
    public function execute(Enrollment $enrollment, string $stepId): void
    {
        $workspace = Workspace::query()->findOrFail($enrollment->workspace_id);
        $owner = $enrollment->owner_id === null ? null : User::query()->memberOf($workspace)->find($enrollment->owner_id);
        throw_unless($owner instanceof User, ExecutionRefused::class, 'owner');
        $owner->forceFill(['current_workspace_id' => $workspace->id])->setRelation('currentWorkspace', $workspace);
        $this->execution->execute($owner, $enrollment, $stepId);

        $row = Enrollment::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $workspace->id)->with('run')->findOrFail($enrollment->id);
        throw_if($row->address === null, ExecutionRefused::class, 'address');
        throw_if($this->delivery->suppressed($workspace->id, [$row->address]) !== [], ExecutionRefused::class, 'suppressed');

        $mailbox = $this->terms->mailbox($workspace->id, $owner->id, $row->connected_account_id);
        $detection = ReplyDetection::of($mailbox);
        throw_if($detection->state === ReplyDetection::GAP, ExecutionRefused::class, (string) $detection->reason);
        throw_if($mailbox instanceof ConnectedAccount && SendingAllowance::of($mailbox)->isEmpty(), ExecutionRefused::class, AutomationHold::LIMIT);
        throw_if($row->pendingSignal() !== null, ExecutionRefused::class, 'reply_check');
        $signals = $this->delivery->openSignals($row);
        throw_if($signals === 'stalled', ExecutionRefused::class, 'signal_stalled');
        throw_if($signals === 'pending', DeliveryWaiting::class, 'signals');
        throw_unless($detection->coversSince($this->delivery->lastOutgoingAt($row)), DeliveryWaiting::class, ReplyDetection::STALE);
    }
}
