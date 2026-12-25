<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Queries;

use App\Enums\CredentialStatus;
use App\Enums\WorkspaceCapability;
use App\Models\Scopes\WorkspaceScope;
use App\Models\User;
use App\Models\Workspace;
use App\Queries\Tokens\LiveAgentCredentialsQuery;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as BaseCollection;
use Relaticle\EmailIntegration\Data\AgentConnection;
use Relaticle\EmailIntegration\EmailIntegrationServiceProvider;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\Sequences\Data\PlanTerms;
use Relaticle\Sequences\Data\ReplyDetection;
use Relaticle\Sequences\Data\Step;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Models\MailboxConsent;
use Relaticle\Sequences\Models\MailboxRequest;
use Relaticle\Sequences\Models\PlanApproval;
use Relaticle\Sequences\Models\Sequence;
use Relaticle\Sequences\Models\SequenceVersion;

final readonly class AuthorityQuery
{
    public const WorkspaceCapability ACTIVATES = WorkspaceCapability::MembersManage;

    private const array NOTHING = [
        'state' => 'tasks', 'version' => null, 'terms' => null, 'digest' => null, 'approval' => null, 'senders' => [],
        'unavailable' => null, 'unreviewed' => false, 'earlier' => [], 'canActivate' => false, 'activators' => [],
        'sendsMail' => false, 'writes' => [],
    ];

    public function __construct(
        private PlanTermsQuery $terms,
        private MembersQuery $members,
        private LiveAgentCredentialsQuery $credentials,
        private DeliveryQuery $delivery,
        private RecordChangesQuery $changes,
        private MailboxChoiceQuery $choices,
    ) {}

    /** @return array<string, mixed> */
    public function forUser(User $user, Sequence $sequence): array
    {
        $workspace = $user->currentWorkspace;
        abort_unless($workspace && $user->can('view', $sequence), 403);
        $version = $this->published($sequence);
        $approvals = $this->approvals([$sequence]);
        $earlier = $this->earlier($approvals, [$sequence])[$sequence->id] ?? [];
        $resting = [...self::NOTHING, 'state' => $sequence->draft->isUnattended() ? 'draft' : 'tasks', 'version' => $version?->ordinal];
        if (! $this->publishesUnattended($sequence) && $earlier === []) {
            return $resting;
        }

        $context = $this->context($workspace);
        $name = static fn (?string $id): ?string => $id === null ? null : ($context['members']->get($id)->name ?? (string) __('sequences::sequences.former_member'));
        $shared = [...$resting,
            'canActivate' => $user->can('activate', $sequence),
            'activators' => $context['activators']->pluck('name')->values()->all(),
            'earlier' => array_map(static fn (array $row): array => [...$row, 'by' => $name($row['by'])], $earlier),
        ];
        if (! $version instanceof SequenceVersion || ! $this->publishesUnattended($sequence)) {
            return $shared;
        }

        $terms = $this->terms->compose($version, $sequence->enabled, $context['senders']);
        $own = $approvals->where('version_id', $version->id);
        $live = $own->firstWhere('revoked_at', null);
        $shown = $live ?? $own->last();
        $senders = $this->senders($user, $sequence, $terms, $live, $context['members'], $shared['canActivate']);

        return [...$shared,
            'state' => $this->derive($terms, $shown, $context['managers'], $version->definition->sendsMail()),
            'terms' => $terms,
            'digest' => $shared['canActivate'] ? $terms->digest() : null,
            'approval' => $shown instanceof PlanApproval ? [
                'id' => $shown->id, 'by' => $name($shown->activated_by), 'at' => $shown->created_at,
                'revoked_by' => $name($shown->revoked_by), 'revoked_at' => $shown->revoked_at,
            ] : null,
            'senders' => $senders,
            'sendsMail' => $version->definition->sendsMail(),
            'writes' => $this->writes($version),
            'unreviewed' => array_any($senders, static fn (array $sender): bool => ! $sender['reviewed']),
            'unavailable' => match (true) {
                ! $version->definition->sendsMail() => null,
                ! EmailIntegrationServiceProvider::enabled() => 'integration',
                $terms->senders === [] => 'mailbox',
                default => null,
            },
        ];
    }

    /**
     * @param  array<array-key, Sequence>  $sequences
     * @return array<string, array{state: string, earlier: int}>
     */
    public function states(array $sequences): array
    {
        $approvals = $this->approvals($sequences);
        $earlier = $this->earlier($approvals, $sequences);
        $unattended = array_filter($sequences, $this->publishesUnattended(...));
        $context = $unattended === [] ? null : $this->context(Workspace::query()->findOrFail(array_first($unattended)->workspace_id));
        $states = [];
        foreach ($sequences as $sequence) {
            $version = $this->published($sequence);
            $state = $sequence->draft->isUnattended() ? 'draft' : 'tasks';
            if ($context !== null && $version instanceof SequenceVersion && $this->publishesUnattended($sequence)) {
                $own = $approvals->where('version_id', $version->id);
                $state = $this->derive($this->terms->compose($version, $sequence->enabled, $context['senders']),
                    $own->firstWhere('revoked_at', null) ?? $own->last(), $context['managers'], $version->definition->sendsMail());
            }
            $count = count($earlier[$sequence->id] ?? []);
            $states[$sequence->id] = ['state' => $state === 'tasks' && $count > 0 ? 'earlier' : $state, 'earlier' => $count];
        }

        return $states;
    }

    /**
     * @param  array<array-key, array{owner: ?string, mailbox: ?string}>  $starts  the owner of each run and the mailbox chosen for it
     * @return array<array-key, list<string>> the reasons each start is refused, by the same key
     */
    public function startRefusals(User $actor, SequenceVersion $version, array $starts, ?AgentConnection $connection): array
    {
        if (! $version->definition->isUnattended()) {
            return [];
        }
        $standing = $this->standing($version);
        $plan = $this->planRefusal($standing, starting: true);
        if (! $version->definition->sendsMail()) {
            return array_map(static fn (): array => $plan === null ? [] : [$plan], $starts);
        }
        if (! EmailIntegrationServiceProvider::enabled()) {
            return array_map(static fn (): array => ['integration'], $starts);
        }
        $credential = $connection?->isCredential() === true;
        $grant = $credential && $this->callerRefusal($version->workspace_id, $actor, $connection) !== null ? 'start_grant' : null;
        $mailboxes = array_map(static fn (array $start): ?string => $standing['terms']->mailboxOf((string) $start['owner'], $start['mailbox']), $starts);
        $gaps = $this->delivery->gaps($version->workspace_id, array_filter($mailboxes));
        $refusals = [];
        foreach ($starts as $key => ['owner' => $ownerId]) {
            $refusals[$key] = array_values(array_filter($ownerId === null ? [$plan, $grant] : [
                $plan,
                $this->senderRefusal($standing, $ownerId, $mailboxes[$key]),
                $gaps[$key] ?? null,
                $credential && $ownerId !== $actor->id ? 'start_owner' : null,
                $grant,
            ]));
        }

        return $refusals;
    }

    public function executionRefusal(SequenceVersion $version, Enrollment $enrollment, User $owner, Step $step): ?string
    {
        if ($step->isRecordStep()) {
            return $this->planRefusal($this->standing($version));
        }
        if (! EmailIntegrationServiceProvider::enabled()) {
            return 'integration';
        }
        $standing = $this->standing($version);

        return $this->planRefusal($standing)
            ?? $this->senderRefusal($standing, $owner->id, $this->terms->mailbox($version->workspace_id, $owner->id, $enrollment->connected_account_id)?->id)
            ?? $this->connectionRefusal($version->workspace_id, $enrollment->credential_user_id, $enrollment->oauth_client_id, $enrollment->personal_access_token_id);
    }

    public function callerRefusal(string $workspaceId, User $actor, AgentConnection $connection): ?string
    {
        return $connection->holdsSendGrant
            ? $this->connectionRefusal($workspaceId, $actor->id, $connection->oauthClientId, $connection->personalAccessTokenId)
            : 'grant';
    }

    private function connectionRefusal(string $workspaceId, ?string $userId, ?string $oauthClientId, ?int $personalAccessTokenId): ?string
    {
        if ($oauthClientId === null && $personalAccessTokenId === null) {
            return null;
        }
        if ($userId === null) {
            return 'connection_revoked';
        }
        $status = $this->credentials->sendStatus($userId, $workspaceId, $oauthClientId, $personalAccessTokenId);
        if ($status !== CredentialStatus::Live) {
            return match ($status) {
                CredentialStatus::Expired => 'connection_expired',
                CredentialStatus::Ungranted => 'grant',
                default => 'connection_revoked',
            };
        }

        return User::query()->find($userId)?->hasWorkspaceCapability($workspaceId, WorkspaceCapability::EmailAgentSend) === true ? null : 'grant';
    }

    /**
     * @return array{terms: PlanTerms, live: ?PlanApproval, revoked: bool, activator: bool, consents: Collection<int, MailboxConsent>}
     */
    private function standing(SequenceVersion $version): array
    {
        $approvals = PlanApproval::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $version->workspace_id)
            ->where('sequence_id', $version->sequence_id)->where('version_id', $version->id)->orderBy('id')->get();
        $live = $approvals->firstWhere('revoked_at', null);

        return [
            'terms' => $this->terms->forVersion($version),
            'live' => $live,
            'revoked' => $approvals->isNotEmpty(),
            'activator' => $live instanceof PlanApproval
                && User::query()->find($live->activated_by)?->hasWorkspaceCapability($version->workspace_id, self::ACTIVATES) === true,
            'consents' => MailboxConsent::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $version->workspace_id)
                ->where('sequence_id', $version->sequence_id)->get(),
        ];
    }

    /** @param  array{terms: PlanTerms, live: ?PlanApproval, revoked: bool, activator: bool, consents: Collection<int, MailboxConsent>}  $standing */
    private function planRefusal(array $standing, bool $starting = false): ?string
    {
        $live = $standing['live'];
        if (! $live instanceof PlanApproval) {
            return $standing['revoked'] ? 'plan_revoked' : 'plan';
        }
        $reviewed = $live->reviewed();
        if (! hash_equals($live->digest, $reviewed->digest()) || ! $reviewed->sameWork($standing['terms'])) {
            return 'plan_changed';
        }
        if (! $standing['activator']) {
            return 'activator';
        }

        return $starting && $standing['terms']->acceptsStarts && ! $reviewed->acceptsStarts ? 'plan_closed' : null;
    }

    /** @param  array{terms: PlanTerms, live: ?PlanApproval, revoked: bool, activator: bool, consents: Collection<int, MailboxConsent>}  $standing */
    private function senderRefusal(array $standing, string $ownerId, ?string $mailboxId): ?string
    {
        if ($mailboxId === null) {
            return 'mailbox';
        }
        if ($standing['live']?->reviewed()->names($ownerId, $mailboxId) === false) {
            return 'sender';
        }
        $given = $standing['consents']->where('connected_account_id', $mailboxId)->where('user_id', $ownerId);

        return match (true) {
            $given->contains('revoked_at', null) => null,
            $given->isEmpty() => 'consent',
            default => 'consent_revoked',
        };
    }

    /** @return array<string, list<array{key: string, label: string, text: ?string}>> */
    private function writes(SequenceVersion $version): array
    {
        $writes = [];
        foreach ($version->definition->steps as $step) {
            if ($step->kind === 'update') {
                $writes[$step->id] = $this->changes->listed($version->workspace_id, $step, $version->definition->timezone);
            }
        }

        return $writes;
    }

    /** @param  Collection<string, User>  $managers */
    private function derive(PlanTerms $terms, ?PlanApproval $shown, Collection $managers, bool $sendsMail): string
    {
        $reviewed = $shown?->reviewed();

        return match (true) {
            $sendsMail && ! EmailIntegrationServiceProvider::enabled() => 'off',
            ! $shown instanceof PlanApproval => 'inactive',
            $shown->revoked_at !== null => 'revoked',
            ! $managers->has($shown->activated_by) => 'lapsed',
            ! hash_equals($shown->digest, $reviewed->digest()), ! $reviewed->sameWork($terms), $terms->acceptsStarts && ! $reviewed->acceptsStarts => 'wider',
            default => 'active',
        };
    }

    /**
     * @return array{members: Collection<string, User>, managers: Collection<string, User>, activators: Collection<string, User>, senders: list<array{user_id: string, mailbox_id: string, address: string}>}
     */
    private function context(Workspace $workspace): array
    {
        [$members, $owners] = $this->members->of($workspace);
        $managers = $this->members->holding($workspace, $members, self::ACTIVATES);

        return [
            'members' => $members,
            'managers' => $managers,
            'activators' => $managers->filter(static fn (User $member): bool => $member->hasVerifiedEmail()),
            'senders' => $this->terms->senders($workspace->id, $owners),
        ];
    }

    /**
     * @param  Collection<string, User>  $members
     * @return list<array<string, mixed>>
     */
    private function senders(User $user, Sequence $sequence, PlanTerms $terms, ?PlanApproval $live, Collection $members, bool $manages): array
    {
        $consents = MailboxConsent::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $sequence->workspace_id)
            ->where('sequence_id', $sequence->id)->orderBy('id')->get();
        $asked = MailboxRequest::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $sequence->workspace_id)
            ->where('sequence_id', $sequence->id)->where('status', MailboxRequest::PENDING)->pluck('connected_account_id')->all();
        $askable = $user->can('enroll', $sequence) ? $this->choices->askable($sequence, $members->only(array_column($terms->senders, 'user_id')))->modelKeys() : [];
        $current = array_map(static fn (array $sender): array => [...$sender, 'current' => true], $terms->senders);
        $lingering = $consents->whereNull('revoked_at')
            ->reject(static fn (MailboxConsent $consent): bool => $terms->names($consent->user_id, $consent->connected_account_id));
        $addresses = $lingering->isEmpty() ? new BaseCollection : ConnectedAccount::withTrashed()->where('workspace_id', $sequence->workspace_id)
            ->whereKey($lingering->pluck('connected_account_id')->all())->pluck('email_address', 'id');
        $candidates = [...$current, ...$lingering->map(static fn (MailboxConsent $consent): array => [
            'user_id' => $consent->user_id, 'mailbox_id' => $consent->connected_account_id,
            'address' => $addresses->get($consent->connected_account_id), 'current' => false,
        ])->values()->all()];
        $rows = array_map(static function (array $sender) use ($consents, $members, $user, $manages, $live, $asked, $askable): array {
            $given = $consents->where('connected_account_id', $sender['mailbox_id'])->where('user_id', $sender['user_id']);
            $consent = $given->firstWhere('revoked_at', null);
            $own = $sender['user_id'] === $user->id;

            return [...$sender,
                'address' => $own || $manages ? $sender['address'] : null,
                'name' => $members->get($sender['user_id'])->name ?? __('sequences::sequences.former_member'),
                'consent' => match (true) {
                    $consent instanceof MailboxConsent => 'given',
                    $given->isNotEmpty() => 'revoked',
                    default => 'missing',
                },
                'consent_id' => $consent?->id,
                'own' => $own,
                'asked' => in_array($sender['mailbox_id'], $asked, true),
                'canAsk' => ! $own && $sender['current'] && in_array($sender['user_id'], $askable, true),
                'reviewed' => ! $sender['current'] || $live?->reviewed()->names($sender['user_id'], $sender['mailbox_id']) !== false,
                'canRevoke' => $consent instanceof MailboxConsent && ($own || $manages),
            ];
        }, $candidates);
        usort($rows, static fn (array $a, array $b): int => [! $a['own'], ! $a['current'], $a['name']] <=> [! $b['own'], ! $b['current'], $b['name']]);
        $detections = $this->delivery->detections($sequence->workspace_id, array_values(array_unique(array_column($rows, 'mailbox_id'))));

        return array_map(static function (array $row) use ($detections): array {
            $detection = $detections[$row['mailbox_id']] ?? ReplyDetection::of(null);

            return [...$row, 'detection' => [
                'state' => $detection->state, 'reason' => $detection->reason, 'since' => $detection->since, 'action' => $detection->action,
                'canConfirm' => $row['own'] && $detection->action === 'confirm', 'seen' => $detection->seen,
            ]];
        }, $rows);
    }

    private function publishesUnattended(Sequence $sequence): bool
    {
        $version = $sequence->relationLoaded('publishedVersion') ? $sequence->publishedVersion : null;

        return $version instanceof SequenceVersion && $version->definition->isUnattended();
    }

    private function published(Sequence $sequence): ?SequenceVersion
    {
        if (! $sequence->relationLoaded('publishedVersion')) {
            $sequence->setRelation('publishedVersion', $sequence->published_version_id === null ? null : SequenceVersion::query()
                ->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $sequence->workspace_id)
                ->where('sequence_id', $sequence->id)->find($sequence->published_version_id));
        }

        return $sequence->publishedVersion;
    }

    /**
     * @param  array<array-key, Sequence>  $sequences
     * @return Collection<int, PlanApproval>
     */
    private function approvals(array $sequences): Collection
    {
        $holding = array_filter($sequences, function (Sequence $sequence): bool {
            $version = $this->published($sequence);

            return $version instanceof SequenceVersion && ($version->ordinal > 1 || $version->definition->isUnattended());
        });
        if ($holding === []) {
            return new Collection;
        }

        return PlanApproval::query()->withoutGlobalScope(WorkspaceScope::class)
            ->whereIn('workspace_id', array_unique(array_column($holding, 'workspace_id')))
            ->whereIn('sequence_id', array_column($holding, 'id'))->orderBy('id')->get();
    }

    /**
     * @param  Collection<int, PlanApproval>  $approvals
     * @param  array<array-key, Sequence>  $sequences
     * @return array<string, list<array{approval_id: string, version: int, runs: int, by: string, at: mixed}>>
     */
    private function earlier(Collection $approvals, array $sequences): array
    {
        $published = array_column($sequences, 'published_version_id', 'id');
        $live = $approvals->filter(static fn (PlanApproval $approval): bool => $approval->revoked_at === null
            && ($published[$approval->sequence_id] ?? null) !== $approval->version_id);
        if ($live->isEmpty()) {
            return [];
        }
        $running = Enrollment::query()->withoutGlobalScope(WorkspaceScope::class)->toBase()
            ->join('sequence_runs', 'sequence_runs.id', '=', 'sequence_enrollments.run_id')
            ->join('sequence_versions', 'sequence_versions.id', '=', 'sequence_runs.version_id')
            ->whereIn('sequence_enrollments.workspace_id', $live->pluck('workspace_id')->unique()->all())
            ->whereNull('sequence_enrollments.ended_at')->whereIn('sequence_runs.version_id', $live->pluck('version_id')->all())
            ->groupBy('sequence_runs.version_id', 'sequence_versions.ordinal')
            ->selectRaw('sequence_runs.version_id, sequence_versions.ordinal, count(*) as runs')->get()->keyBy('version_id');
        $rows = [];
        foreach ($live as $approval) {
            $version = $running->get($approval->version_id);
            if ($version !== null) {
                $rows[$approval->sequence_id][] = ['approval_id' => $approval->id, 'version' => (int) $version->ordinal, 'runs' => (int) $version->runs,
                    'by' => $approval->activated_by, 'at' => $approval->created_at];
            }
        }

        return $rows;
    }
}
