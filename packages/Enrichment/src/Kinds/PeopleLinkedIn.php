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
use App\Queries\CustomAttributes\OpenValueQuery;
use App\Support\CurrentWorkspace;
use App\Support\EmailAddress;
use Closure;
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
use Relaticle\Enrichment\EnrichmentAccess;
use Relaticle\Enrichment\Enums\EnrichmentField;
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
        private CompanyDomainMatcher $domains,
        private AutomatedSenderMatcher $automated,
        private OpenValueQuery $openValues,
    ) {}

    public function offers(User $user, People $person): bool
    {
        $workspace = resolve(CurrentWorkspace::class)->get()?->getKey();

        return $workspace === $person->workspace_id && EnrichmentAccess::offered($user, $person->workspace_id) && $user->can('update', $person)
            && $person->customAttributes()->active()->where('code', PeopleField::LINKEDIN->value)->where('type', PeopleField::LINKEDIN->getFieldType())->exists();
    }

    public function inputs(User $actor, Model $record): ?LookupInputs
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
        if ($this->suppressions->suppressed($record->id, $this->fullName($record), $linkedin, ...$addresses)) {
            return null;
        }

        if ($linkedin !== null) {
            return new LookupInputs($record->id, [], $linkedin, null);
        }

        $emails = array_values(array_unique(array_filter($addresses, fn (string $email): bool => filter_var($email, FILTER_VALIDATE_EMAIL) !== false
            && ! preg_match(self::ROLE_ADDRESS, $email) && ! $this->automated->matches($email))));
        // The fingerprint hashes this list, so a rename or a new company never makes a queued row stale.
        sort($emails);

        return $emails === [] ? null : new LookupInputs($record->id, $emails, null, null);
    }

    public function ceilingMicro(LookupInputs $inputs): int
    {
        $calls = $inputs->linkedin === null
            ? [[TregEndpoint::GetLeadsPerson, []], [TregEndpoint::DescovoIdentity, ['mode' => 'standard']], [TregEndpoint::HarvestProfile, []]]
            : [[TregEndpoint::HarvestProfile, []]];

        return array_sum(array_map(static fn (array $call): int => $call[0]->ceilingMicro($call[1]), $calls));
    }

    public function lookup(Enrichment $row, Model $record, LookupInputs $inputs, int $deadline): ?Candidate
    {
        throw_unless($record instanceof People, UnexpectedValueException::class);
        $this->client->assertReady($deadline);
        $ceiling = $this->ceilingMicro($inputs);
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

        $candidate = $this->find($this->ordered($record, $inputs), $call, $this->suppressions->suppressed(...));
        throw_if(hrtime(true) >= $deadline, DomainException::class, 'failed');
        $this->recheck($row, $record);

        return ! $candidate instanceof Candidate || $this->suppressions->suppressed($candidate->values['linkedin'])
            ? null
            : $this->offer($record, $candidate, $row->writtenTargets());
    }

    public function selfSaving(Model $record, Candidate $candidate): array
    {
        $name = $record instanceof People && in_array($candidate->source, ['email', 'link'], true)
            ? $this->nameEvidence($record, $candidate)
            : null;
        if ($name === null) {
            return [];
        }

        $saving = array_fill_keys(array_intersect(['linkedin', 'photo', 'name'], array_keys($candidate->values)), $name);
        $employer = $this->employerAgrees($record, $candidate);
        $agreeing = array_intersect(['job_title', 'company'], array_keys(array_filter($candidate->values, filled(...))));

        return $employer === null ? $saving : $saving + array_fill_keys($agreeing, "{$name}+{$employer}");
    }

    public function open(Model $record, Candidate $candidate): array
    {
        if (! $record instanceof People) {
            return [];
        }

        $record->loadMissing('customAttributeValues.customAttribute');
        $empty = fn (PeopleField $field): bool => ($attribute = $this->attribute($record, $field)) instanceof CustomAttribute
            && $this->openValues->open($record, $attribute);

        return array_keys(array_filter([
            'linkedin' => isset($candidate->values['linkedin']) && $empty(PeopleField::LINKEDIN),
            'photo' => isset($candidate->values['photo']) && ! $record->hasMedia(MediaCollection::Avatar->value),
            'job_title' => isset($candidate->values['job_title']) && $empty(PeopleField::JOB_TITLE),
            'name' => isset($candidate->values['name']) && str_contains($record->name, '@'),
            'company' => isset($candidate->values['company']) && $this->openValues->openRelation($record, 'company'),
        ]));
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

    /** @param array<string, mixed> $params */
    private function restrict(LookupInputs $inputs, array $params): void
    {
        $one = $params['url'] ?? $params['email'] ?? $params['items'][0]['email'] ?? null;
        if (is_string($one)) {
            $this->suppressions->suppress($one);

            return;
        }

        $this->suppressions->suppress($inputs->personId, ...$inputs->emails);
    }

    /** @param list<string> $written */
    private function offer(People $person, Candidate $candidate, array $written): Candidate
    {
        $company = $person->company_id === null ? $this->exactCompany($person, $candidate) : null;
        $full = $candidate->withValues($candidate->values + ($company instanceof Company ? ['company' => $company->getKey()] : []));

        // A written value stays on offer, because a refresh may replace it while it is untouched.
        return $full->withValues(array_intersect_key($full->values, array_flip(['linkedin', ...$this->open($person, $full), ...$written])));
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
        $addresses = array_map(
            fn (string $email): string => str_replace(' ', '', $this->plain(Str::before($email, '@'))),
            $this->personalAddresses($person),
        );

        return mb_strlen($surname) >= 4 && array_any($addresses, static fn (string $local): bool => str_contains($local, $surname)) ? 'address' : null;
    }

    private function employerAgrees(People $person, Candidate $candidate): ?string
    {
        $person->loadMissing('company');
        $company = $person->company;
        $domain = Company::domainFrom($candidate->fields[EnrichmentField::EmployerDomain->value] ?? null);
        $url = LinkedInUrl::company($candidate->fields[EnrichmentField::EmployerUrl->value] ?? null);
        $employer = $candidate->fields[EnrichmentField::Employer->value] ?? null;
        $name = is_string($employer) ? $this->plain($employer) : '';
        $hosts = [
            ...array_map(fn (string $email): string => $this->domains->host(Str::afterLast($email, '@')), $this->values($person, PeopleField::EMAILS)),
            ...($company instanceof Company ? $this->companyHosts($company) : []),
        ];

        return match (true) {
            $domain !== null && $this->domains->skippedHosts($person->workspace_id)->doesntContain($this->domains->host($domain))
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
            $encoded = addcslashes(Str::afterLast($url, '/'), '%_\\');
            $decoded = addcslashes(rawurldecode(Str::afterLast($url, '/')), '%_\\');
            $linked = Company::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $person->workspace_id)
                ->whereHas('customAttributeValues', fn (Builder $value): Builder => $value
                    ->where(static function (Builder $match) use ($decoded, $encoded): void {
                        $match->whereRaw('json_value::text ilike ?', ["%{$decoded}%"]);
                        if ($encoded !== $decoded) {
                            $match->orWhereRaw('json_value::text ilike ?', ["%{$encoded}%"]);
                        }
                    })
                    ->whereHas('customAttribute', fn (Builder $field): Builder => $field->where('code', CompanyField::LINKEDIN->value)))
                ->get()
                ->first(fn (Company $company): bool => in_array($url, $this->companyLinks($company), true));
            if ($linked instanceof Company) {
                return $linked;
            }
        }

        $domain = Company::domainFrom($candidate->fields[EnrichmentField::EmployerDomain->value] ?? null);

        return $domain !== null && $this->domains->skippedHosts($person->workspace_id)->doesntContain($this->domains->host($domain))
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
        return array_values(array_filter(array_map(
            fn (string $domain): ?string => ($host = Company::domainFrom($domain)) !== null ? $this->domains->host($host) : null,
            $this->values($company, CompanyField::DOMAINS),
        ), is_string(...)));
    }

    /** @return list<string> */
    private function personalAddresses(People $person): array
    {
        return array_values(array_unique(array_filter(
            array_map(EmailAddress::canonicalize(...), $this->values($person, PeopleField::EMAILS)),
            fn (string $email): bool => filter_var($email, FILTER_VALIDATE_EMAIL) !== false
                && ! preg_match(self::ROLE_ADDRESS, $email)
                && ! $this->automated->matches($email),
        )));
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

    private function ordered(People $person, LookupInputs $inputs): LookupInputs
    {
        // One person gets one paid chain, and it stops at the first address a provider knows.
        $name = $this->fullName($person);
        $surname = $name === null ? '' : str_replace(' ', '', $this->plain(Str::afterLast(Str::squish($name), ' ')));
        $person->loadMissing('company');
        $hosts = $person->company instanceof Company ? $this->companyHosts($person->company) : [];
        $stored = array_map(EmailAddress::canonicalize(...), $this->values($person, PeopleField::EMAILS));
        $rank = fn (string $email): array => [match (true) {
            mb_strlen($surname) >= 4 && str_contains(str_replace(' ', '', $this->plain(Str::before($email, '@'))), $surname) => 0,
            in_array($this->domains->host(Str::afterLast($email, '@')), $hosts, true) => 1,
            default => 2,
        }, array_search($email, $stored, true)];
        $emails = $inputs->emails;
        usort($emails, static fn (string $first, string $second): int => $rank($first) <=> $rank($second));

        return new LookupInputs($inputs->personId, $emails, $inputs->linkedin, $inputs->domain);
    }

    private function fullName(People $person): ?string
    {
        return ! str_contains($person->name, '@') && preg_match('/\pL.*\s+.*\pL/u', $person->name) ? $person->name : null;
    }

    /**
     * @param  Closure(TregEndpoint, array<string, mixed>, string): ?array<array-key, mixed>  $call
     * @param  Closure(string): bool  $withheld
     */
    private function find(LookupInputs $inputs, Closure $call, Closure $withheld): ?Candidate
    {
        if ($inputs->linkedin !== null) {
            $profile = $withheld($inputs->linkedin) ? null : $this->fetch($call, $inputs->linkedin);
            $answered = LinkedInUrl::profile($profile['url'] ?? null);
            if ($profile === null || ($answered !== null && $withheld($answered))) {
                return null;
            }

            // A renamed profile answers under its new address, and the saved link is never rewritten.
            return $this->candidate(['url' => $inputs->linkedin] + $profile, $answered === null || $answered === $inputs->linkedin ? 'link' : 'link_renamed');
        }

        foreach ($inputs->emails as $email) {
            $found = $this->byEmail($call, $email);
            if ($found === null) {
                continue;
            }

            $url = LinkedInUrl::profile($found['url'] ?? null) ?? throw new UnexpectedValueException;
            try {
                $profile = $withheld($url) ? null : $this->profile($call, $url);
            } catch (CeilingReached) {
                $profile = null;
            }

            $known = array_filter($profile ?? [], static fn (mixed $value): bool => $value !== null);

            return $this->candidate($known + $found, $profile === null ? 'finder' : 'email');
        }

        return null;
    }

    /**
     * @param  Closure(TregEndpoint, array<string, mixed>, string): ?array<array-key, mixed>  $call
     * @return array<array-key, mixed>|null
     */
    private function byEmail(Closure $call, string $email): ?array
    {
        return $call(TregEndpoint::GetLeadsPerson, ['items' => [['email' => $email]]], $email)
            ?? $call(TregEndpoint::DescovoIdentity, ['email' => $email, 'mode' => 'lite'], "lite:{$email}")
            ?? $call(TregEndpoint::DescovoIdentity, ['email' => $email, 'mode' => 'standard'], "standard:{$email}");
    }

    /**
     * @param  Closure(TregEndpoint, array<string, mixed>, string): ?array<array-key, mixed>  $call
     * @return array<array-key, mixed>|null
     */
    private function profile(Closure $call, string $url): ?array
    {
        try {
            $profile = $this->fetch($call, $url);
        } catch (DomainException $error) {
            throw_unless($error->getMessage() === 'restricted', $error);

            return null;
        }

        return LinkedInUrl::profile($profile['url'] ?? null) === $url ? $profile : null;
    }

    /**
     * @param  Closure(TregEndpoint, array<string, mixed>, string): ?array<array-key, mixed>  $call
     * @return array<array-key, mixed>|null
     */
    private function fetch(Closure $call, string $url): ?array
    {
        return $call(TregEndpoint::HarvestProfile, ['main' => 'true', 'url' => $url], $url);
    }

    /** @param array<array-key, mixed> $profile */
    private function candidate(array $profile, string $source): Candidate
    {
        $company = $this->text($profile['company'] ?? null);

        return new Candidate(
            id: (string) Str::uuid(),
            values: array_filter([
                'linkedin' => LinkedInUrl::profile($profile['url'] ?? null) ?? throw new UnexpectedValueException,
                'photo' => $this->text($profile['photo_url'] ?? null),
                'job_title' => $this->text($profile['title'] ?? null),
                'name' => $this->text($profile['name'] ?? null),
            ], is_string(...)),
            source: $source,
            fields: $this->fields($profile, $company),
        );
    }

    /**
     * @param  array<array-key, mixed>  $profile
     * @return array<string, string|int>
     */
    private function fields(array $profile, ?string $company): array
    {
        $fields = ['first_name' => $this->text($profile['first_name'] ?? null), 'last_name' => $this->text($profile['last_name'] ?? null)];
        foreach (['headline', 'about', 'city', 'region', 'country', 'job_start_date', 'seniority'] as $key) {
            $fields[$key] = $this->text($profile[$key] ?? null);
        }

        return array_filter([
            ...$fields,
            EnrichmentField::Employer->value => $company,
            EnrichmentField::EmployerUrl->value => LinkedInUrl::company($profile['company_url'] ?? null),
            EnrichmentField::EmployerDomain->value => $this->text($profile['company_domain'] ?? null),
            EnrichmentField::Connections->value => is_int($profile['connections'] ?? null) ? $profile['connections'] : null,
        ], static fn (string|int|null $value): bool => $value !== null);
    }

    private function text(mixed $value): ?string
    {
        throw_if($value !== null && (! is_string($value) || ! mb_check_encoding($value, 'UTF-8')), UnexpectedValueException::class);

        return $value === null || trim($value) === '' ? null : trim($value);
    }
}
