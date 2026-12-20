<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Queries;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Relaticle\EmailIntegration\Enums\EmailParticipantRole;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Models\Scopes\VisibleEmailScope;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Models\RunMessage;

final readonly class LinkableMessagesQuery
{
    /** @return Collection<int, Email> */
    public function recent(User $user, Enrollment $enrollment, int $limit = 8): Collection
    {
        return $this->sentTo($user, $enrollment)
            ->whereNotIn('id', RunMessage::query()->where('workspace_id', $enrollment->workspace_id)->where('run_id', $enrollment->run_id)->select('email_id'))
            ->with('connectedAccount')->latest('sent_at')->limit($limit)->get();
    }

    public function find(User $user, Enrollment $enrollment, string $emailId): ?Email
    {
        return $this->sentTo($user, $enrollment)->find($emailId);
    }

    /** @return Builder<Email> */
    private function sentTo(User $user, Enrollment $enrollment): Builder
    {
        $workspace = $user->currentWorkspace;

        return Email::query()->withGlobalScope('visible', new VisibleEmailScope($user))
            ->where('workspace_id', $workspace->id)->where('workspace_id', $enrollment->workspace_id)
            ->whereIn('connected_account_id', ConnectedAccount::query()->ownedBy($user, $workspace)->select('id'))
            ->sent()
            ->whereHas('participants', static fn (Builder $participant): Builder => $participant
                ->whereIn('role', [EmailParticipantRole::TO->value, EmailParticipantRole::CC->value])
                ->whereRaw('lower(email_address) = ?', [(string) $enrollment->address]));
    }
}
