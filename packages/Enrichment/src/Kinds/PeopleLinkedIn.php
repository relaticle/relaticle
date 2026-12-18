<?php

declare(strict_types=1);

namespace Relaticle\Enrichment\Kinds;

use App\Enums\CustomAttributes\CompanyField;
use App\Enums\CustomAttributes\PeopleField;
use App\Enums\MediaCollection;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\People;
use App\Models\Scopes\WorkspaceScope;
use App\Models\User;
use App\Support\CurrentWorkspace;
use App\Support\EmailAddress;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Normalizer;
use Relaticle\EmailIntegration\Support\AutomatedSenderMatcher;
use Relaticle\EmailIntegration\Support\CompanyDomainMatcher;
use Relaticle\Enrichment\Contracts\Kind;
use Relaticle\Enrichment\Data\Candidate;
use Relaticle\Enrichment\Data\LookupInputs;
use Relaticle\Enrichment\Data\LookupOutcome;
use Relaticle\Enrichment\EnrichmentAccess;
use Relaticle\Enrichment\Enums\EnrichmentField;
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
    public const array TARGETS = ['linkedin', 'photo', 'job_title', 'name', 'company'];

    private const string ROLE_ADDRESS = '/^(?:[a-z]+[-_])?(?:abuse|accounts?|admin|billing|careers|contact|do[-_.]?not[-_.]?reply|enquir(?:y|ies)|finance|hello|help|helpdesk|hr'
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

        return new LookupOutcome(
            $kept === [] ? EnrichmentStatus::NoMatch : EnrichmentStatus::Review,
            array_map(fn (Candidate $candidate): Candidate => $this->offer($record, $candidate, $row->writtenTargets()), $kept),
        );
    }

    public function selfSaving(Model $record, Candidate $candidate): array
    {
        $name = $record instanceof People && in_array($candidate->evidence[0]['key'] ?? null, ['email', 'link'], true)
            ? $this->nameEvidence($record, $candidate)
            : null;
        if ($name === null) {
            return [];
        }

        $saving = array_fill_keys(array_intersect(['linkedin', 'photo', 'name'], array_keys($candidate->values)), $name);
        $employer = $this->employerAgrees($record, $candidate);

        // Creating a company always waits for a member.
        $agreeing = array_intersect(['job_title', 'company'], array_keys(array_filter($candidate->values, filled(...))));

        return $employer === null ? $saving : $saving + array_fill_keys($agreeing, "{$name}+{$employer}");
    }

    public function open(Model $record, Candidate $candidate): array
    {
        if (! $record instanceof People) {
            return [];
        }

        $record->loadMissing('customAttributeValues.customAttribute');
        $empty = fn (PeopleField $field): bool => $this->attribute($record, $field) instanceof CustomAttribute
            && array_filter($this->values($record, $field), filled(...)) === [];

        return array_keys(array_filter([
            'linkedin' => isset($candidate->values['linkedin']) && $empty(PeopleField::LINKEDIN),
            'photo' => isset($candidate->values['photo']) && ! $record->hasMedia(MediaCollection::Avatar->value),
            'job_title' => isset($candidate->values['job_title']) && $empty(PeopleField::JOB_TITLE),
            'name' => isset($candidate->values['name']) && str_contains($record->name, '@'),
            'company' => isset($candidate->values['company']) && $record->company_id === null,
        ]));
    }

    /** @return list<string> */
    public function identity(People $person): array
    {
        return array_values(array_filter([
            $person->getKey(),
            ...array_map(EmailAddress::canonicalize(...), $this->values($person, PeopleField::EMAILS)),
            ...array_map(LinkedInUrl::profile(...), $this->values($person, PeopleField::LINKEDIN)),
        ], is_string(...)));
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

    /** @param list<string> $written */
    private function offer(People $person, Candidate $candidate, array $written): Candidate
    {
        $company = $person->company_id === null ? $this->exactCompany($person, $candidate) : null;
        $employer = $company?->getKey() ?? (isset($candidate->profile['company']) ? '' : null);
        $full = $candidate->withValues($candidate->values + ($employer === null ? [] : ['company' => $employer]));

        return $full->withValues(array_intersect_key($full->values, array_flip(['linkedin', ...array_diff($this->open($person, $full), $written)])));
    }

    private function nameEvidence(People $person, Candidate $candidate): ?string
    {
        $first = $candidate->fields['first_name'] ?? null;
        $last = $candidate->fields['last_name'] ?? null;
        if (! is_string($last)) {
            return null;
        }

        if (is_string($first) && ! str_contains($person->name, '@') && $this->plain($person->name) === $this->plain("{$first} {$last}")) {
            return 'full_name';
        }

        $surname = str_replace(' ', '', $this->plain($last));
        $addresses = array_map(fn (string $email): string => str_replace(' ', '', $this->plain(Str::before($email, '@'))), $this->values($person, PeopleField::EMAILS));

        return mb_strlen($surname) >= 4 && array_any($addresses, static fn (string $local): bool => str_contains($local, $surname)) ? 'address' : null;
    }

    private function employerAgrees(People $person, Candidate $candidate): ?string
    {
        $person->loadMissing('company');
        $company = $person->company;
        $domain = $candidate->fields[EnrichmentField::EmployerDomain->value] ?? null;
        $url = LinkedInUrl::company($candidate->fields[EnrichmentField::EmployerUrl->value] ?? null);
        $employer = $candidate->fields[EnrichmentField::Employer->value] ?? null;
        $name = is_string($employer) ? $this->plain($employer) : '';
        $hosts = [
            ...array_map(fn (string $email): string => $this->domains->host(Str::afterLast($email, '@')), $this->values($person, PeopleField::EMAILS)),
            ...($company instanceof Company ? $this->companyHosts($company) : []),
        ];

        return match (true) {
            is_string($domain) && $this->domains->skippedHosts($person->workspace_id)->doesntContain($this->domains->host($domain))
                && in_array($this->domains->host($domain), $hosts, true) => 'employer_domain',
            $url !== null && $company instanceof Company && in_array($url, $this->companyLinks($company), true) => 'employer_linkedin',
            $name !== '' && $company instanceof Company && $name === $this->plain($company->name) => 'employer_name',
            default => null,
        };
    }

    private function exactCompany(People $person, Candidate $candidate): ?Company
    {
        $url = LinkedInUrl::company($candidate->fields[EnrichmentField::EmployerUrl->value] ?? null);
        if ($url !== null) {
            $slug = addcslashes(rawurldecode(Str::afterLast($url, '/')), '%_\\');
            $linked = Company::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $person->workspace_id)
                ->whereHas('customAttributeValues', fn (Builder $value): Builder => $value->whereRaw('json_value::text ilike ?', ["%{$slug}%"])
                    ->whereHas('customAttribute', fn (Builder $field): Builder => $field->where('code', CompanyField::LINKEDIN->value)))
                ->get()
                ->first(fn (Company $company): bool => in_array($url, $this->companyLinks($company), true));
            if ($linked instanceof Company) {
                return $linked;
            }
        }

        $domain = $candidate->fields[EnrichmentField::EmployerDomain->value] ?? null;

        return is_string($domain) && $this->domains->skippedHosts($person->workspace_id)->doesntContain($this->domains->host($domain))
            ? $this->domains->firstMatching($domain, $person->workspace_id)
            : null;
    }

    /** @return list<string> */
    private function companyLinks(Company $company): array
    {
        return array_values(array_filter(array_map(LinkedInUrl::company(...), $this->values($company, CompanyField::LINKEDIN)), is_string(...)));
    }

    /** @return list<string> */
    private function companyHosts(Company $company): array
    {
        return array_map(
            fn (string $domain): string => $this->domains->host(Str::before(Str::after($domain, '://'), '/')),
            $this->values($company, CompanyField::DOMAINS),
        );
    }

    private function plain(string $text): string
    {
        $folded = Normalizer::normalize(mb_convert_case($text, MB_CASE_FOLD, 'UTF-8'), Normalizer::NFKD) ?: '';

        return Str::squish((string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', (string) preg_replace('/\p{M}+/u', '', $folded)));
    }

    private function attribute(People|Company $record, PeopleField|CompanyField $field): ?CustomAttribute
    {
        $attribute = $record->customAttributes()->active()->where('code', $field->value)->where('type', $field->getFieldType())->first();

        return $attribute instanceof CustomAttribute ? $attribute : null;
    }

    /** @return list<string> */
    private function values(People|Company $record, PeopleField|CompanyField $field): array
    {
        $record->loadMissing('customAttributeValues.customAttribute');
        $attribute = $record->customAttributeValues->pluck('customAttribute')->first(
            static fn (mixed $attribute): bool => $attribute instanceof CustomAttribute && $attribute->active
                && $attribute->code === $field->value && $attribute->type === $field->getFieldType(),
        );

        return array_values(array_filter(Arr::wrap($attribute instanceof CustomAttribute ? $record->getCustomAttributeValue($attribute) : null), is_string(...)));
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

        return $this->companyLinks($person->company)[0] ?? null;
    }
}
