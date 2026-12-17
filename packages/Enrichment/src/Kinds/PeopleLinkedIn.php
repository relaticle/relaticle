<?php

declare(strict_types=1);

namespace Relaticle\Enrichment\Kinds;

use App\Enums\CustomAttributes\CompanyField;
use App\Enums\CustomAttributes\PeopleField;
use App\Models\People;
use App\Models\User;
use App\Support\CurrentWorkspace;
use App\Support\EmailAddress;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Relaticle\EmailIntegration\Support\AutomatedSenderMatcher;
use Relaticle\EmailIntegration\Support\CompanyDomainMatcher;
use Relaticle\Enrichment\Contracts\Kind;
use Relaticle\Enrichment\Data\Candidate;
use Relaticle\Enrichment\Data\LookupInputs;
use Relaticle\Enrichment\Data\LookupOutcome;
use Relaticle\Enrichment\EnrichmentAccess;
use Relaticle\Enrichment\Enums\EnrichmentStatus;
use Relaticle\Enrichment\Enums\TregEndpoint;
use Relaticle\Enrichment\Exceptions\BudgetSpent;
use Relaticle\Enrichment\Exceptions\CeilingReached;
use Relaticle\Enrichment\LinkedInUrl;
use Relaticle\Enrichment\Models\Enrichment;
use Relaticle\Enrichment\Suppressions;
use Relaticle\Enrichment\TregClient;
use Throwable;
use UnexpectedValueException;

final readonly class PeopleLinkedIn implements Kind
{
    private const string ROLE_ADDRESS = '/^(?:abuse|accounts?|admin|billing|careers|contact|do-?not-?reply|enquir(?:y|ies)|finance|hello|help|helpdesk|hr'
        .'|info|invoices?|jobs|legal|mailer-daemon|marketing|newsletters?|no[-_.]?reply|notifications?|office|orders?|postmaster|press|privacy'
        .'|sales|security|services?|support|team|webmaster)(?:\d+|[-._](?:\d+|[a-z]{1,2}\d*))?(?:\+[^@]*)?@/i';

    public function __construct(
        private Suppressions $suppressions,
        private TregClient $client,
        private PeopleLinkedInSearch $search,
        private CompanyDomainMatcher $domains,
        private AutomatedSenderMatcher $automated,
    ) {}

    public function offers(User $user, People $person): bool
    {
        $workspace = resolve(CurrentWorkspace::class)->get()?->getKey();

        return $workspace === $person->workspace_id && EnrichmentAccess::offered($user, $person->workspace_id) && $user->can('update', $person)
            && $person->customAttributes()->active()->where('code', PeopleField::LINKEDIN->value)->where('type', PeopleField::LINKEDIN->getFieldType())->exists();
    }

    public function inputs(User $actor, Model $record, bool $automatic = false): ?LookupInputs
    {
        // The panel memoizes membership on the user, even across a multi-step lookup.
        $fresh = $actor->fresh();
        if (! $record instanceof People || ! $fresh || ! $this->offers($fresh, $record)) {
            return null;
        }

        $record->loadMissing('customAttributeValues.customAttribute');
        $links = array_map(LinkedInUrl::profile(...), $this->values($record, PeopleField::LINKEDIN));
        $linkedin = array_find($links, static fn (?string $link): bool => $link !== null);
        $addresses = array_map(EmailAddress::canonicalize(...), $this->values($record, PeopleField::EMAILS));
        $name = $this->fullName($record);
        if ($this->suppressions->suppressed($record->id, $name, $linkedin, ...$addresses)) {
            return null;
        }

        if ($linkedin !== null) {
            return new LookupInputs($record->id, [], $linkedin, null, null, null);
        }

        $emails = array_values(array_unique(array_filter($addresses, fn (string $email): bool => filter_var($email, FILTER_VALIDATE_EMAIL) !== false
            && ! preg_match(self::ROLE_ADDRESS, $email) && ! $this->automated->matches($email))));
        $company = $name === null ? null : $this->companyName($record);
        if ($emails === [] && ($automatic || $company === null)) {
            return null;
        }

        return new LookupInputs($record->id, $emails, null, $name, $company, $name === null || $company !== null ? null : $this->domain($record, $emails));
    }

    public function preview(LookupInputs $inputs): array
    {
        $calls = $inputs->linkedin === null ? [
            ...($inputs->emails === [] ? [] : [[TregEndpoint::GetLeadsPerson, [], 1], [TregEndpoint::DescovoIdentity, ['mode' => 'standard'], 1]]),
            ...($inputs->name === null ? [] : [[TregEndpoint::SerperSearch, [], 1]]),
            [TregEndpoint::HarvestProfile, [], $inputs->name === null ? 1 : 3],
        ] : [[TregEndpoint::HarvestProfile, [], 1]];

        $recipients = [];
        $ceiling = 0;
        foreach ($calls as [$endpoint, $params, $times]) {
            $recipients[] = $endpoint->recipient();
            $ceiling += $endpoint->ceilingMicro($params) * $times;
        }

        return ['recipients' => array_values(array_unique($recipients)), 'ceiling_micro' => $ceiling, 'credits' => 1];
    }

    public function lookup(Enrichment $row, Model $record, LookupInputs $inputs, int $deadline): LookupOutcome
    {
        throw_unless($record instanceof People, UnexpectedValueException::class);
        $this->client->assertReady($deadline);
        $ceiling = $this->preview($inputs)['ceiling_micro'];
        $spent = 0;
        $call = function (TregEndpoint $endpoint, array $params, string $subject) use ($row, $record, $inputs, $deadline, $ceiling, &$spent): ?array {
            throw_if($spent + $endpoint->ceilingMicro($params) > $ceiling, CeilingReached::class);
            $this->recheck($row, $record);
            throw_if(hrtime(true) >= $deadline - 10_000_000, DomainException::class, 'failed');

            try {
                $answer = $this->client->request($endpoint, $params, $deadline, $row->callKey($endpoint, $subject));
            } catch (BudgetSpent $error) {
                // The call was never sent, so the row counts no lookup for it.
                throw $error;
            } catch (Throwable $error) {
                $spent += $this->account($row);
                if ($error instanceof DomainException && $error->getMessage() === 'restricted') {
                    $this->restrict($inputs, $params);
                }

                throw $error;
            }

            $spent += $this->account($row);

            return $answer;
        };

        $candidates = $this->search->candidates(
            $inputs, $this->fullName($record), $this->employer($record), $call,
            fn (string $url): bool => $this->withheld($row, $url),
        );
        throw_if(hrtime(true) >= $deadline, DomainException::class, 'failed');
        $this->recheck($row, $record);
        $kept = array_values(array_filter($candidates, fn (Candidate $candidate): bool => ! $this->withheld($row, $candidate->values['linkedin'])));

        return new LookupOutcome($kept === [] ? EnrichmentStatus::NoMatch : EnrichmentStatus::Review, $kept);
    }

    public function selfSaving(Model $record, Candidate $candidate): array
    {
        return [];
    }

    private function recheck(Enrichment $row, Model $record): void
    {
        $actor = $row->requested_by === null ? null : User::query()->find($row->requested_by);
        throw_unless($actor && EnrichmentAccess::offered($actor, $row->workspace_id), DomainException::class, 'forbidden');
        $fresh = $record->newQuery()->whereKey($record->getKey())->first();
        throw_unless($fresh, DomainException::class, 'record_missing');
        throw_unless($this->inputs($actor, $fresh)?->matches($row->inputs_fingerprint), DomainException::class, 'stale');
    }

    private function account(Enrichment $row): int
    {
        $row->increment('lookups');
        if ($this->client->lastCost() > 0) {
            $row->increment('cost_micro', $this->client->lastCost());
        }

        return $this->client->lastCost();
    }

    private function withheld(Enrichment $row, string $url): bool
    {
        return $this->suppressions->suppressed($url)
            || array_intersect($row->dismissed ?? [], $this->suppressions->digests($url)) !== [];
    }

    /** @param array<string, mixed> $params */
    private function restrict(LookupInputs $inputs, array $params): void
    {
        $one = $params['url'] ?? $params['email'] ?? $params['items'][0]['email'] ?? null;
        if (is_string($one)) {
            $this->suppressions->suppress($one);

            return;
        }

        $this->suppressions->suppress($inputs->personId, $inputs->name, ...$inputs->emails);
    }

    /** @return list<string> */
    private function values(People $person, PeopleField $field): array
    {
        $attribute = $person->customAttributes()->active()->where('code', $field->value)->where('type', $field->getFieldType())->first();

        return array_values(array_filter(Arr::wrap($attribute ? $person->getCustomAttributeValue($attribute) : null), is_string(...)));
    }

    private function fullName(People $person): ?string
    {
        return ! str_contains($person->name, '@') && preg_match('/\pL.*\s+.*\pL/u', $person->name) ? $person->name : null;
    }

    private function companyName(People $person): ?string
    {
        $person->loadMissing('company');
        $name = trim((string) $person->company?->name);

        return $name === '' ? null : $name;
    }

    /** @param list<string> $emails */
    private function domain(People $person, array $emails): ?string
    {
        $public = $this->domains->skippedHosts($person->workspace_id);

        return array_find(
            array_map(fn (string $email): string => $this->domains->host(Str::afterLast($email, '@')), $emails),
            static fn (string $host): bool => $public->doesntContain($host),
        );
    }

    private function employer(People $person): ?string
    {
        $person->loadMissing('company');
        if (! $person->company) {
            return null;
        }

        $person->company->loadMissing('customAttributeValues.customAttribute');
        $field = $person->company->customAttributes()->active()->where('code', CompanyField::LINKEDIN->value)
            ->where('type', CompanyField::LINKEDIN->getFieldType())->first();
        $links = $field ? $person->company->getCustomAttributeValue($field) : [];

        return array_find(
            array_map(LinkedInUrl::company(...), Arr::wrap($links)),
            static fn (?string $link): bool => $link !== null,
        );
    }
}
