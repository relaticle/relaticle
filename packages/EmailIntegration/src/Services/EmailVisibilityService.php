<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Services;

use App\Enums\CustomAttributes\CompanyField;
use App\Enums\CustomAttributes\PeopleField;
use App\Features\EmailIntegration;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\CustomAttributeValue;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\Scopes\WorkspaceScope;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceInvitation;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Str;
use Laravel\Pennant\Feature;
use Relaticle\EmailIntegration\Data\VisibleCommunicationIntelligence;
use Relaticle\EmailIntegration\Enums\ConnectionStrength;
use Relaticle\EmailIntegration\Enums\EmailBlocklistType;
use Relaticle\EmailIntegration\Enums\EmailVisibilityEnforcement;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Models\EmailBlocklist;
use Relaticle\EmailIntegration\Models\Meeting;
use Relaticle\EmailIntegration\Models\Scopes\VisibleEmailScope;
use Relaticle\EmailIntegration\Models\Scopes\VisibleMeetingScope;
use Relaticle\EmailIntegration\Models\WorkspaceEmailBlocklist;
use Relaticle\EmailIntegration\Support\BlocklistDomainMatcher;
use Relaticle\EmailIntegration\Support\CompanyDomainMatcher;
use Relaticle\EmailIntegration\Support\SkippedHosts;

final class EmailVisibilityService
{
    /**
     * @var array<string, Collection<int, WorkspaceEmailBlocklist>>
     */
    private array $workspaceEntryCache = [];

    public function __construct(
        private readonly PreferredEmailCopyService $preferredCopies,
        private readonly CompanyDomainMatcher $domainMatcher,
    ) {}

    /**
     * @var array<string, array<int, lowercase-string>>
     */
    private array $workspaceDomainCache = [];

    /**
     * @var array<string, array<int, lowercase-string>>
     */
    private array $workspaceMemberEmailCache = [];

    /**
     * @var array<string, Collection<int, EmailBlocklist>>
     */
    private array $accountBlocklistCache = [];

    /**
     * @var array<string, ?Workspace>
     */
    private array $workspaceCache = [];

    /**
     * @var array<string, SkippedHosts>
     */
    private array $publicDomainCache = [];

    /**
     * @var array<string, ?CustomAttribute>
     */
    private array $customAttributeCache = [];

    public function isHiddenFromOwner(Email $email): bool
    {
        $email->loadMissing('participants');

        return $this->isHiddenFromOwnerFor(
            (string) $email->workspace_id,
            $email->connected_account_id,
            $email->participants->pluck('email_address')->all(),
        );
    }

    public function isHiddenFromTeammate(Email $email): bool
    {
        if ($email->is_internal) {
            return true;
        }

        if ($this->isHiddenFromOwner($email)) {
            return true;
        }

        return $this->allParticipantsAreProtected($email);
    }

    public function isMeetingHiddenFromViewer(Meeting $meeting, User $viewer): bool
    {
        $meeting->loadMissing(['connectedAccount']);

        $attendeeAddresses = $meeting->attendees()
            ->pluck('email_address')
            ->filter()
            ->values()
            ->all();

        $hideAddresses = $attendeeAddresses;

        if (filled($meeting->organizer_email)) {
            $hideAddresses[] = $meeting->organizer_email;
        }

        $isOwner = $meeting->connectedAccount?->user_id === $viewer->getKey();

        if ($this->isHiddenFromOwnerFor(
            (string) $meeting->workspace_id,
            $meeting->connected_account_id,
            $hideAddresses,
        )) {
            return true;
        }

        if ($isOwner) {
            return false;
        }

        if (resolve(MeetingRespondentResolver::class)->userIdentityIsListedAttendee($viewer, $meeting)) {
            return false;
        }

        return $this->allAddressesAreProtected($attendeeAddresses, (string) $meeting->workspace_id);
    }

    /**
     * Emails this viewer may see on the record. The denormalized `email_count`
     * column is unscoped and would leak private mail.
     */
    public function visibleEmailCount(Company|Opportunity|People $record, User $viewer): int
    {
        if ($this->hidesRecordMailbox($record)) {
            return 0;
        }

        $query = $record->emails();

        $this->preferredCopies->restrictToVisiblePreferredCopies($query->getQuery(), $viewer);

        return $query->count();
    }

    public function visibleEmailCountBadge(Company|Opportunity|People $record, User $viewer): ?string
    {
        $count = $this->visibleEmailCount($record, $viewer);

        if ($count < 1) {
            return null;
        }

        if ($count > 99) {
            return '99+';
        }

        return (string) $count;
    }

    /**
     * Communication-intelligence metrics scoped to mail and meetings the viewer may
     * see on this record. Denormalized CRM counters include hidden teammate mail.
     *
     * Includes first and last interaction, email and calendar timestamps, the next
     * meeting, connection strength, and the teammate with the strongest tie.
     */
    public function visibleCommunicationIntelligence(Company|Opportunity|People $record, User $viewer): VisibleCommunicationIntelligence
    {
        if ($this->hidesRecordMailbox($record)) {
            return new VisibleCommunicationIntelligence;
        }

        $emailsQuery = $record->emails();

        $this->preferredCopies->restrictToVisiblePreferredCopies($emailsQuery->getQuery(), $viewer);

        $emailAggregates = $emailsQuery
            ->reorder()
            ->toBase()
            ->selectRaw('count(*) as email_count')
            ->selectRaw('min(emails.sent_at) as first_email_at')
            ->selectRaw('max(emails.sent_at) as last_email_at')
            ->first();

        $now = now();

        $meetingAggregates = $record->meetings()
            ->withGlobalScope('visible', new VisibleMeetingScope($viewer))
            ->reorder()
            ->toBase()
            ->selectRaw('min(case when starts_at <= ? then starts_at end) as first_meeting_at', [$now])
            ->selectRaw('max(case when starts_at <= ? then starts_at end) as last_meeting_at', [$now])
            ->selectRaw('min(case when starts_at > ? then starts_at end) as next_meeting_at', [$now])
            ->first();

        [$connectionStrength, $strongestConnectionName] = $this->connectionFor($record, $viewer, $now);

        return new VisibleCommunicationIntelligence(
            emailCount: (int) ($emailAggregates->email_count ?? 0),
            firstEmailAt: $this->timestampOrNull($emailAggregates->first_email_at ?? null),
            lastEmailAt: $this->timestampOrNull($emailAggregates->last_email_at ?? null),
            firstMeetingAt: $this->timestampOrNull($meetingAggregates->first_meeting_at ?? null),
            lastMeetingAt: $this->timestampOrNull($meetingAggregates->last_meeting_at ?? null),
            nextMeetingAt: $this->timestampOrNull($meetingAggregates->next_meeting_at ?? null),
            connectionStrength: $connectionStrength,
            strongestConnectionName: $strongestConnectionName,
        );
    }

    /**
     * Linking a coming meeting stores its start as the last interaction. Until it starts, read the real one.
     */
    public function lastInteractionAt(Company|Opportunity|People $record, User $viewer): ?CarbonInterface
    {
        if (! $record->last_interaction_at?->isFuture()) {
            return $record->last_interaction_at;
        }

        return Feature::active(EmailIntegration::class) ? $this->visibleCommunicationIntelligence($record, $viewer)->lastInteractionAt() : null;
    }

    /**
     * Protected people and companies keep their mailbox empty on the record page,
     * even when mixed threads with unprotected contacts stay visible elsewhere.
     */
    public function hidesRecordMailbox(Model $record): bool
    {
        if (! $record instanceof People && ! $record instanceof Company) {
            return false;
        }

        return $this->recordMailboxHiddenEnforcement($record) instanceof EmailVisibilityEnforcement;
    }

    /**
     * Records of this model whose mailbox the workspace hides, for list surfaces that rank by mail.
     *
     * @return list<string>
     */
    public function hiddenMailboxRecordIds(Model $model, string $workspaceId): array
    {
        $field = match (true) {
            $model instanceof Company => $this->customAttributeFor($workspaceId, 'company', CompanyField::DOMAINS->value),
            $model instanceof People => $this->customAttributeFor($workspaceId, 'people', PeopleField::EMAILS->value),
            default => null,
        };
        $workspace = $this->workspace($workspaceId);

        if (! $field instanceof CustomAttribute || ! $workspace instanceof Workspace) {
            return [];
        }

        $ruleDomains = collect($this->workspaceDomains($workspace))
            ->merge($this->workspaceMemberEmails($workspaceId))
            ->merge($this->workspaceEntries($workspaceId)->pluck('value'))
            ->map(fn (mixed $value): string => Str::afterLast(strtolower(trim((string) $value)), '@'))
            ->filter()
            ->unique();

        if ($ruleDomains->isEmpty()) {
            return [];
        }

        $column = $field->getValueColumn();
        $matcher = resolve(BlocklistDomainMatcher::class);

        // Every hidden record's identity contains one of these domains, so the LIKE only narrows and hidesRecordMailbox decides.
        $candidateIds = CustomAttributeValue::query()
            ->withoutGlobalScopes()
            ->where('custom_attribute_id', $field->getKey())
            ->where(function (EloquentBuilder $query) use ($ruleDomains, $column, $matcher): void {
                foreach ($ruleDomains as $domain) {
                    $query->orWhereLike($column, '%'.$matcher->escapeLike($domain).'%');
                }
            })
            ->pluck('entity_id');

        if ($candidateIds->isEmpty()) {
            return [];
        }

        return array_values($model->newQuery()
            ->withoutGlobalScope(WorkspaceScope::class)
            ->where('workspace_id', $workspaceId)
            ->whereKey($candidateIds)
            ->with('customAttributeValues.customAttribute')
            ->get()
            ->filter(fn (Model $record): bool => $this->hidesRecordMailbox($record))
            ->map(fn (Model $record): string => (string) $record->getKey())
            ->all());
    }

    public function recordMailboxHiddenEnforcement(People|Company $record): ?EmailVisibilityEnforcement
    {
        $workspaceId = (string) $record->workspace_id;
        $isProtected = false;

        foreach ($this->recordIdentityAddresses($record) as $address) {
            $enforcement = $this->participantEnforcement($address, $workspaceId);

            if ($enforcement === EmailVisibilityEnforcement::Blocked) {
                return EmailVisibilityEnforcement::Blocked;
            }

            if ($enforcement === EmailVisibilityEnforcement::Protected) {
                $isProtected = true;
            }
        }

        foreach ($this->recordIdentityDomains($record) as $domain) {
            $enforcement = $this->participantEnforcement("mailbox@{$domain}", $workspaceId);

            if ($enforcement === EmailVisibilityEnforcement::Blocked) {
                return EmailVisibilityEnforcement::Blocked;
            }

            if ($enforcement === EmailVisibilityEnforcement::Protected) {
                $isProtected = true;
            }
        }

        return $isProtected ? EmailVisibilityEnforcement::Protected : null;
    }

    /**
     * @return array{heading: string, description: string}|null
     */
    public function recordMailboxHiddenCopy(People|Company|Opportunity $record): ?array
    {
        $enforcement = $record instanceof Opportunity ? null : $this->recordMailboxHiddenEnforcement($record);

        if (! $enforcement instanceof EmailVisibilityEnforcement) {
            return null;
        }

        $key = match ($enforcement) {
            EmailVisibilityEnforcement::Blocked => 'blocked',
            EmailVisibilityEnforcement::Protected => 'protected',
        };

        return [
            'heading' => (string) __("filament/pages/record-emails.{$key}.heading"),
            'description' => (string) __("filament/pages/record-emails.{$key}.description"),
        ];
    }

    /**
     * Hidden communications must not advance shared communication-intelligence metrics.
     */
    public function countsTowardCommunicationIntelligence(Email $email): bool
    {
        if ($this->isHiddenFromOwner($email)) {
            return false;
        }

        if ($email->is_internal) {
            return false;
        }

        return ! $this->allParticipantsAreProtected($email);
    }

    public function meetingCountsTowardCommunicationIntelligence(Meeting $meeting): bool
    {
        $meeting->loadMissing(['attendees.contact', 'connectedAccount']);

        $addresses = $meeting->attendees
            ->pluck('email_address')
            ->filter()
            ->values()
            ->all();

        if (filled($meeting->organizer_email)) {
            $addresses[] = $meeting->organizer_email;
        }

        if ($this->isHiddenFromOwnerFor(
            (string) $meeting->workspace_id,
            $meeting->connected_account_id,
            $addresses,
        )) {
            return false;
        }

        return ! $this->allAddressesAreProtected($addresses, (string) $meeting->workspace_id);
    }

    public function normalizeDomainInput(string $value): ?string
    {
        return $this->hostFromDomainValue($value);
    }

    /**
     * Blocked workspace entries, workspace member addresses and domains, and
     * mailbox-only blocklists must not spawn CRM records.
     */
    public function suppressesRecordCreation(string $address, string $workspaceId, ?string $connectedAccountId): bool
    {
        if ($this->isWorkspaceMemberEmail($address, $workspaceId)) {
            return true;
        }

        if ($this->isOnWorkspaceDomain($address, $workspaceId)) {
            return true;
        }

        if ($this->matchesCustomEntry($address, $workspaceId, EmailVisibilityEnforcement::Blocked)) {
            return true;
        }

        return $this->matchesAccountBlocklistAddress($address, $connectedAccountId);
    }

    /**
     * @param  Collection<int, WorkspaceEmailBlocklist>  $customEntries
     * @return array<int, array{key: string, address: string, enforcement: string, enforcement_value: string, source: string, is_system: bool, type?: string, include_subdomains?: bool, entry_id?: string, updated_at?: string}>
     */
    public function visibilityTableRows(Workspace $workspace, Collection $customEntries): array
    {
        $systemRows = [
            [
                'key' => 'system-members',
                'address' => (string) __('filament/pages/email-privacy-settings.visibility.table.members_row'),
                'enforcement' => EmailVisibilityEnforcement::Protected->getLabel(),
                'enforcement_value' => EmailVisibilityEnforcement::Protected->value,
                'source' => (string) __('filament/pages/email-privacy-settings.visibility.table.system_default'),
                'is_system' => true,
            ],
        ];

        $workspaceDomains = $this->workspaceDomains($workspace);
        $memberEmails = $this->memberEmailsForWorkspace($workspace);

        foreach ($workspaceDomains as $domain) {
            $systemRows[] = [
                'key' => 'system-domain-'.$domain,
                'address' => $domain,
                'enforcement' => EmailVisibilityEnforcement::Protected->getLabel(),
                'enforcement_value' => EmailVisibilityEnforcement::Protected->value,
                'source' => (string) __('filament/pages/email-privacy-settings.visibility.table.system_default'),
                'is_system' => true,
            ];
        }

        $customRows = $customEntries
            ->reject(function (WorkspaceEmailBlocklist $entry) use ($workspaceDomains, $memberEmails): bool {
                $value = strtolower($entry->value);

                return match ($entry->type) {
                    EmailBlocklistType::DOMAIN => in_array($value, $workspaceDomains, true),
                    EmailBlocklistType::EMAIL => in_array($value, $memberEmails, true),
                };
            })
            ->map(function (WorkspaceEmailBlocklist $entry): array {
                $enforcement = $entry->enforcement_level;
                $creator = $entry->creator;

                return [
                    'key' => 'custom-'.$entry->getKey(),
                    'address' => $entry->value,
                    'type' => $entry->type->value,
                    'include_subdomains' => $entry->include_subdomains,
                    'enforcement' => $enforcement->getLabel(),
                    'enforcement_value' => $enforcement->value,
                    'source' => $creator->name ?? (string) __('filament/pages/email-privacy-settings.visibility.table.unknown_user'),
                    'is_system' => false,
                    'entry_id' => $entry->getKey(),
                    'updated_at' => $entry->updated_at?->isoFormat('ll'),
                ];
            })
            ->all();

        return [...$systemRows, ...$customRows];
    }

    /**
     * @return array<int, lowercase-string>
     */
    public function workspaceDomains(Workspace $workspace): array
    {
        $workspaceId = $workspace->getKey();

        if (isset($this->workspaceDomainCache[$workspaceId])) {
            return $this->workspaceDomainCache[$workspaceId];
        }

        $domains = collect();

        foreach ($workspace->allUsers() as $user) {
            $domain = $this->domainFromEmail((string) $user->email);

            if ($domain !== null && ! $this->isPublicEmailDomain($domain, $workspace)) {
                $domains->push($domain);
            }
        }

        ConnectedAccount::query()
            ->where('workspace_id', $workspaceId)
            ->pluck('email_address')
            ->each(function (mixed $emailAddress) use ($domains, $workspace): void {
                $domain = $this->domainFromEmail((string) $emailAddress);

                if ($domain !== null && ! $this->isPublicEmailDomain($domain, $workspace)) {
                    $domains->push($domain);
                }
            });

        return $this->workspaceDomainCache[$workspaceId] = $domains
            ->map(fn (string $domain): string => strtolower($domain))
            ->unique()
            ->sort()
            ->values()
            ->all();
    }

    /**
     * @return list<string>
     */
    public function recordIdentityAddresses(People|Company $record): array
    {
        if (! $record instanceof People) {
            return [];
        }

        $field = $this->customAttributeFor((string) $record->workspace_id, 'people', PeopleField::EMAILS->value);

        if (! $field instanceof CustomAttribute) {
            return [];
        }

        $record->loadMissing('customAttributeValues.customAttribute');

        return $this->stringList($record->getCustomAttributeValue($field));
    }

    /**
     * @return list<string>
     */
    public function recordIdentityDomains(People|Company $record): array
    {
        if (! $record instanceof Company) {
            return [];
        }

        $field = $this->customAttributeFor((string) $record->workspace_id, 'company', CompanyField::DOMAINS->value);

        if (! $field instanceof CustomAttribute) {
            return [];
        }

        $record->loadMissing('customAttributeValues.customAttribute');

        $hosts = [];

        foreach ($this->stringList($record->getCustomAttributeValue($field)) as $value) {
            $host = $this->hostFromDomainValue($value);

            if ($host !== null) {
                $hosts[] = $host;
            }
        }

        return $hosts;
    }

    private function customAttributeFor(string $workspaceId, string $entityType, string $code): ?CustomAttribute
    {
        $key = "{$workspaceId}:{$entityType}:{$code}";

        if (! array_key_exists($key, $this->customAttributeCache)) {
            $field = CustomAttribute::query()
                ->withoutGlobalScopes()
                ->where('tenant_id', $workspaceId)
                ->where('entity_type', $entityType)
                ->where('code', $code)
                ->first();

            $this->customAttributeCache[$key] = $field instanceof CustomAttribute ? $field : null;
        }

        return $this->customAttributeCache[$key];
    }

    /**
     * @return list<string>
     */
    private function stringList(mixed $value): array
    {
        return array_values(array_filter(
            Arr::wrap($value),
            fn (mixed $item): bool => is_string($item) && $item !== '',
        ));
    }

    private function hostFromDomainValue(string $value): ?string
    {
        $value = strtolower(trim($value));
        $value = (string) Str::of($value)->replaceStart('https://', '')->replaceStart('http://', '');

        if (str_starts_with($value, '@')) {
            $value = substr($value, 1);
        }

        $host = Str::before(Str::before($value, '/'), ':');

        if ($host === '' || ! preg_match('/^[a-z0-9.-]+\.[a-z]{2,}$/', $host)) {
            return null;
        }

        return $host;
    }

    private function allParticipantsAreProtected(Email $email): bool
    {
        $email->loadMissing('participants');

        return $this->allAddressesAreProtected(
            $email->participants->pluck('email_address')->all(),
            (string) $email->workspace_id,
        );
    }

    /**
     * @param  array<int, mixed>  $addresses
     */
    private function allAddressesAreProtected(array $addresses, string $workspaceId): bool
    {
        if ($addresses === []) {
            return false;
        }

        return array_all(
            $addresses,
            fn (mixed $address): bool => $this->participantEnforcement((string) $address, $workspaceId) === EmailVisibilityEnforcement::Protected,
        );
    }

    /**
     * @param  array<int, mixed>  $addresses
     */
    private function isHiddenFromOwnerFor(string $workspaceId, ?string $connectedAccountId, array $addresses): bool
    {
        foreach ($addresses as $address) {
            $normalized = (string) $address;

            if ($this->matchesAccountBlocklistAddress($normalized, $connectedAccountId)) {
                return true;
            }

            if ($this->matchesCustomEntry($normalized, $workspaceId, EmailVisibilityEnforcement::Blocked)) {
                return true;
            }
        }

        return false;
    }

    private function matchesAccountBlocklistAddress(string $address, ?string $connectedAccountId): bool
    {
        if ($connectedAccountId === null) {
            return false;
        }

        return $this->matchesRows($address, $this->accountBlocklistRows($connectedAccountId));
    }

    /**
     * @return Collection<int, EmailBlocklist>
     */
    private function accountBlocklistRows(string $connectedAccountId): Collection
    {
        return $this->accountBlocklistCache[$connectedAccountId] ??= EmailBlocklist::query()
            ->where('connected_account_id', $connectedAccountId)
            ->get();
    }

    private function participantEnforcement(string $address, string $workspaceId): ?EmailVisibilityEnforcement
    {
        if ($this->matchesCustomEntry($address, $workspaceId, EmailVisibilityEnforcement::Blocked)) {
            return EmailVisibilityEnforcement::Blocked;
        }

        if ($this->isWorkspaceMemberEmail($address, $workspaceId)) {
            return EmailVisibilityEnforcement::Protected;
        }

        if ($this->isOnWorkspaceDomain($address, $workspaceId)) {
            return EmailVisibilityEnforcement::Protected;
        }

        if ($this->matchesCustomEntry($address, $workspaceId, EmailVisibilityEnforcement::Protected)) {
            return EmailVisibilityEnforcement::Protected;
        }

        return null;
    }

    private function isOnWorkspaceDomain(string $address, string $workspaceId): bool
    {
        $workspace = $this->workspace($workspaceId);
        $domain = $this->domainFromEmail($address);

        return $workspace instanceof Workspace
            && $domain !== null
            && in_array($domain, $this->workspaceDomains($workspace), true);
    }

    private function matchesCustomEntry(string $address, string $workspaceId, EmailVisibilityEnforcement $level): bool
    {
        $rows = $this->workspaceEntries($workspaceId)
            ->where('enforcement_level', $level);

        return $this->matchesRows($address, $rows);
    }

    /**
     * @param  Collection<int, WorkspaceEmailBlocklist>|Collection<int, EmailBlocklist>  $rows
     */
    private function matchesRows(string $address, Collection $rows): bool
    {
        $address = strtolower(trim($address));
        $matcher = resolve(BlocklistDomainMatcher::class);

        foreach ($rows as $row) {
            if ($row->type === EmailBlocklistType::EMAIL && strtolower((string) $row->value) === $address) {
                return true;
            }

            if ($row->type === EmailBlocklistType::DOMAIN && $matcher->matchesEmailAddress(
                $address,
                (string) $row->value,
                (bool) $row->include_subdomains,
            )) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return Collection<int, WorkspaceEmailBlocklist>
     */
    private function workspaceEntries(string $workspaceId): Collection
    {
        if (isset($this->workspaceEntryCache[$workspaceId])) {
            return $this->workspaceEntryCache[$workspaceId];
        }

        return $this->workspaceEntryCache[$workspaceId] = WorkspaceEmailBlocklist::query()
            ->where('workspace_id', $workspaceId)
            ->get();
    }

    /**
     * @return array<int, lowercase-string>
     */
    public function memberEmailsForWorkspace(Workspace $workspace): array
    {
        return $this->workspaceMemberEmails($workspace->getKey());
    }

    private function isWorkspaceMemberEmail(string $address, string $workspaceId): bool
    {
        return in_array(strtolower(trim($address)), $this->workspaceMemberEmails($workspaceId), true);
    }

    /**
     * @return array<int, lowercase-string>
     */
    private function workspaceMemberEmails(string $workspaceId): array
    {
        if (isset($this->workspaceMemberEmailCache[$workspaceId])) {
            return $this->workspaceMemberEmailCache[$workspaceId];
        }

        $workspace = $this->workspace($workspaceId);

        if (! $workspace instanceof Workspace) {
            return $this->workspaceMemberEmailCache[$workspaceId] = [];
        }

        $emails = $workspace->allUsers()
            ->pluck('email')
            ->map(fn (string $email): string => strtolower($email));

        ConnectedAccount::query()
            ->where('workspace_id', $workspaceId)
            ->pluck('email_address')
            ->each(function (mixed $emailAddress) use ($emails): void {
                $normalized = strtolower(trim((string) $emailAddress));

                if ($normalized !== '') {
                    $emails->push($normalized);
                }
            });

        WorkspaceInvitation::query()
            ->where('workspace_id', $workspaceId)
            ->pluck('email')
            ->each(function (mixed $emailAddress) use ($emails): void {
                $normalized = strtolower(trim((string) $emailAddress));

                if ($normalized !== '') {
                    $emails->push($normalized);
                }
            });

        return $this->workspaceMemberEmailCache[$workspaceId] = $emails
            ->unique()
            ->values()
            ->all();
    }

    public function isPublicEmailDomain(string $domain, Workspace $workspace): bool
    {
        $workspaceId = (string) $workspace->getKey();

        $this->publicDomainCache[$workspaceId] ??= $this->domainMatcher->skippedHosts($workspaceId);

        return $this->publicDomainCache[$workspaceId]->contains($this->domainMatcher->host($domain));
    }

    public function workspace(string $workspaceId): ?Workspace
    {
        if (! array_key_exists($workspaceId, $this->workspaceCache)) {
            $this->workspaceCache[$workspaceId] = Workspace::query()->find($workspaceId);
        }

        return $this->workspaceCache[$workspaceId];
    }

    private function domainFromEmail(string $email): ?string
    {
        $email = strtolower(trim($email));

        if (! str_contains($email, '@')) {
            return null;
        }

        $domain = Str::afterLast($email, '@');

        return $domain !== '' ? $domain : null;
    }

    private function timestampOrNull(mixed $value): ?CarbonInterface
    {
        if (blank($value)) {
            return null;
        }

        return Date::parse((string) $value);
    }

    /**
     * Recency-weighted frequency of visible emails and meetings, per teammate.
     * Connection strength is the workspace total. Strongest connection is the
     * teammate with the highest score among mail the viewer can see.
     *
     * @return array{0: ConnectionStrength, 1: ?string}
     */
    private function connectionFor(Company|Opportunity|People $record, User $viewer, CarbonInterface $now): array
    {
        $emailScores = $record->emails()
            ->withGlobalScope('visible', new VisibleEmailScope($viewer))
            ->reorder()
            ->toBase()
            ->select('emails.user_id')
            ->selectRaw('coalesce(sum(case when emails.sent_at > ? then 5 when emails.sent_at > ? then 3 when emails.sent_at > ? then 2 when emails.sent_at > ? then 1 else 0.25 end), 0) as score', [
                $now->copy()->subDays(7),
                $now->copy()->subDays(30),
                $now->copy()->subDays(90),
                $now->copy()->subDays(365),
            ])
            ->whereNotNull('emails.sent_at')
            ->groupBy('emails.user_id')
            ->pluck('score', 'user_id');

        $meetingAccountScores = $record->meetings()
            ->withGlobalScope('visible', new VisibleMeetingScope($viewer))
            ->reorder()
            ->toBase()
            ->select('meetings.connected_account_id')
            ->selectRaw('coalesce(sum(case when meetings.starts_at > ? then 5 when meetings.starts_at > ? then 3 when meetings.starts_at > ? then 2 when meetings.starts_at > ? then 1 else 0.25 end), 0) as score', [
                $now->copy()->subDays(7),
                $now->copy()->subDays(30),
                $now->copy()->subDays(90),
                $now->copy()->subDays(365),
            ])
            ->groupBy('meetings.connected_account_id')
            ->pluck('score', 'connected_account_id');

        $accountUserIds = $meetingAccountScores->isEmpty()
            ? collect()
            : ConnectedAccount::query()
                ->whereIn('id', $meetingAccountScores->keys())
                ->pluck('user_id', 'id');

        $scores = [];

        foreach ($emailScores as $userId => $score) {
            $scores[(string) $userId] = (float) $score;
        }

        foreach ($meetingAccountScores as $accountId => $score) {
            $userId = $accountUserIds->get($accountId);

            if ($userId === null) {
                continue;
            }

            $key = (string) $userId;
            $scores[$key] = ($scores[$key] ?? 0.0) + (float) $score;
        }

        $total = array_sum($scores);

        if ($scores === []) {
            return [ConnectionStrength::None, null];
        }

        arsort($scores);
        $strongestUserId = array_key_first($scores);

        $strongest = User::query()->whereKey($strongestUserId)->value('name');

        return [
            ConnectionStrength::fromScore($total),
            is_string($strongest) && $strongest !== '' ? $strongest : null,
        ];
    }
}
