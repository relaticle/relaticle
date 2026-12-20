<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Queries;

use App\Models\Scopes\WorkspaceScope;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Collection;
use Relaticle\EmailIntegration\EmailIntegrationServiceProvider;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\Sequences\Data\PlanTerms;
use Relaticle\Sequences\Data\Step;
use Relaticle\Sequences\Models\Sequence;
use Relaticle\Sequences\Models\SequenceVersion;

final readonly class PlanTermsQuery
{
    public function __construct(private MembersQuery $members) {}

    public function forVersion(SequenceVersion $version): PlanTerms
    {
        $workspace = Workspace::query()->findOrFail($version->workspace_id);
        $sequence = Sequence::query()->withoutGlobalScope(WorkspaceScope::class)
            ->where('workspace_id', $workspace->id)->findOrFail($version->sequence_id);
        [, $owners] = $this->members->of($workspace);

        return $this->compose($version, $sequence->enabled, $this->senders($workspace->id, $owners));
    }

    /** @param  list<array{user_id: string, mailbox_id: string, address: string}>  $senders */
    public function compose(SequenceVersion $version, bool $acceptsStarts, array $senders): PlanTerms
    {
        $definition = $version->definition;
        $synced = EmailIntegrationServiceProvider::enabled();

        return new PlanTerms(
            ['id' => $version->id, 'number' => $version->ordinal],
            array_map($this->step(...), $definition->steps, array_keys($definition->steps)),
            ['days' => $definition->days, 'starts_at' => $definition->startsAt, 'ends_at' => $definition->endsAt, 'timezone' => $definition->timezone],
            ['reply' => $synced, 'meeting' => $synced && $definition->exitOnMeeting, 'stages' => $definition->exitStages],
            $acceptsStarts,
            $synced ? $senders : [],
        );
    }

    /**
     * @param  Collection<string, User>  $owners
     * @return list<array{user_id: string, mailbox_id: string, address: string}>
     */
    public function senders(string $workspaceId, Collection $owners): array
    {
        if (! EmailIntegrationServiceProvider::enabled()) {
            return [];
        }
        $mailboxes = ConnectedAccount::query()->where('workspace_id', $workspaceId)->whereIn('user_id', $owners->keys())
            ->sendable()->defaultFirst()->get()->unique('user_id')->sortBy('user_id');

        return array_values($mailboxes->map(static fn (ConnectedAccount $mailbox): array => [
            'user_id' => $mailbox->user_id, 'mailbox_id' => $mailbox->id, 'address' => $mailbox->email_address,
        ])->all());
    }

    public function mailbox(string $workspaceId, string $userId): ?ConnectedAccount
    {
        if (! EmailIntegrationServiceProvider::enabled()) {
            return null;
        }

        return ConnectedAccount::query()->where('workspace_id', $workspaceId)->where('user_id', $userId)
            ->sendable()->defaultFirst()->first();
    }

    /** @return array<string, mixed> */
    private function step(Step $step, int $index): array
    {
        $timing = ['id' => $step->id, 'position' => $index + 1, 'kind' => $step->kind, 'mode' => $step->mode, 'wait' => $step->gap, 'unit' => $step->unit];

        return match (true) {
            $step->kind === 'note' => [...$timing, 'title' => $step->title, 'body' => $step->body, 'variables' => $step->variables],
            $step->kind === 'update' => [...$timing, 'title' => $step->title, 'entity' => $step->entity, 'changes' => $step->changes],
            $step->isUnattended() => [...$timing, 'subject' => $step->subject, 'body' => $step->body, 'variables' => $step->variables],
            default => [...$timing, 'policy' => $step->policy],
        };
    }
}
