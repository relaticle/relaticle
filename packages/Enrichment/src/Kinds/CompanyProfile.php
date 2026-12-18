<?php

declare(strict_types=1);

namespace Relaticle\Enrichment\Kinds;

use App\Enums\CustomAttributes\CompanyField;
use App\Enums\MediaCollection;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\User;
use App\Support\CurrentWorkspace;
use Closure;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Relaticle\EmailIntegration\Support\CompanyDomainMatcher;
use Relaticle\EmailIntegration\Support\PublicSuffixList;
use Relaticle\Enrichment\Contracts\Kind;
use Relaticle\Enrichment\Data\Candidate;
use Relaticle\Enrichment\Data\LookupInputs;
use Relaticle\Enrichment\Data\LookupOutcome;
use Relaticle\Enrichment\EnrichmentAccess;
use Relaticle\Enrichment\Enums\EnrichmentField;
use Relaticle\Enrichment\Enums\EnrichmentKind;
use Relaticle\Enrichment\Enums\EnrichmentStatus;
use Relaticle\Enrichment\Enums\TregEndpoint;
use Relaticle\Enrichment\Exceptions\BudgetSpent;
use Relaticle\Enrichment\Exceptions\CeilingReached;
use Relaticle\Enrichment\LinkedInUrl;
use Relaticle\Enrichment\Models\Enrichment;
use Relaticle\Enrichment\TregClient;
use Throwable;
use UnexpectedValueException;

final readonly class CompanyProfile implements Kind
{
    public const array TARGETS = ['linkedin', 'name', 'logo'];

    public function __construct(
        private TregClient $client,
        private CompanyDomainMatcher $domains,
        private PublicSuffixList $suffixes,
    ) {}

    public function offers(User $user, Company $company): bool
    {
        $workspace = resolve(CurrentWorkspace::class)->get()?->getKey();

        return $workspace === $company->workspace_id && EnrichmentAccess::offered($user, $company->workspace_id) && $user->can('update', $company);
    }

    public function inputs(User $actor, Model $record, bool $automatic = false): ?LookupInputs
    {
        // The panel memoizes membership on the user, even across a multi-step lookup.
        $fresh = $actor->fresh();
        if (! $record instanceof Company || ! $fresh || ! $this->offers($fresh, $record)) {
            return null;
        }

        $linkedin = array_find(
            array_map(LinkedInUrl::company(...), $this->values($record, CompanyField::LINKEDIN)),
            static fn (?string $link): bool => $link !== null,
        );
        if ($linkedin !== null) {
            return new LookupInputs($record->id, [], $linkedin, null, null, null);
        }

        $domain = $this->domain($record);

        return $domain === null ? null : new LookupInputs($record->id, [], null, null, null, $domain);
    }

    public function preview(LookupInputs $inputs): array
    {
        $calls = $inputs->linkedin === null
            ? [TregEndpoint::GetLeadsCompany, TregEndpoint::Crawl4AiCompany, TregEndpoint::HarvestCompany]
            : [TregEndpoint::HarvestCompany];

        return [
            'recipients' => array_map(static fn (TregEndpoint $endpoint): string => $endpoint->recipient(), $calls),
            'ceiling_micro' => array_sum(array_map(static fn (TregEndpoint $endpoint): int => $endpoint->ceilingMicro(), $calls)),
            'credits' => 1,
            ...($inputs->domain === null ? [] : ['domain' => $inputs->domain]),
        ];
    }

    public function lookup(Enrichment $row, Model $record, LookupInputs $inputs, int $deadline): LookupOutcome
    {
        throw_unless($record instanceof Company, UnexpectedValueException::class);
        $this->client->assertReady($deadline);
        $ceiling = $this->preview($inputs)['ceiling_micro'];
        $spent = 0;
        $call = function (TregEndpoint $endpoint, array $params, string $subject) use ($row, $record, $deadline, $ceiling, &$spent): ?array {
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

                throw $error;
            }

            $spent += $this->account($row);

            return $answer;
        };

        $found = $inputs->linkedin === null ? $this->find($call, (string) $inputs->domain) : [];
        $url = $inputs->linkedin ?? LinkedInUrl::company($found['linkedin_url'] ?? null);
        $page = $found === null || $url === null ? null
            : $call(TregEndpoint::HarvestCompany, ['universalName' => rawurldecode(Str::afterLast($url, '/'))], $url);
        if ($page !== null && LinkedInUrl::company($page['linkedin_url'] ?? null) !== $url) {
            // A page that answers under another address may belong to another company, and so may the link that led to it.
            [$page, $url] = [null, $inputs->linkedin];
        }

        throw_if(hrtime(true) >= $deadline, DomainException::class, 'failed');
        $this->recheck($row, $record);
        if ($found === null || ($inputs->linkedin !== null && $page === null)) {
            return new LookupOutcome(EnrichmentStatus::NoMatch);
        }

        return new LookupOutcome(EnrichmentStatus::Review, [$this->candidate($url, $page ?? [], $found, $inputs->linkedin === null ? 'domain' : 'link')]);
    }

    public function selfSaving(Model $record, Candidate $candidate): array
    {
        // A finder's answer counts only when it echoes the domain asked, so nothing waits for a member.
        return $record instanceof Company ? array_fill_keys(array_keys($candidate->values), $candidate->evidence[0]['key'] ?? 'domain') : [];
    }

    public function open(Model $record, Candidate $candidate): array
    {
        if (! $record instanceof Company) {
            return [];
        }

        $record->loadMissing('customAttributeValues.customAttribute');
        $name = $candidate->values['name'] ?? null;

        return array_keys(array_filter([
            'linkedin' => isset($candidate->values['linkedin']) && $this->attribute($record, CompanyField::LINKEDIN) instanceof CustomAttribute
                && array_filter($this->values($record, CompanyField::LINKEDIN), filled(...)) === [],
            'name' => is_string($name) && $this->labelled($record, $candidate) && mb_strtolower($name) !== mb_strtolower(trim($record->name)),
            'logo' => isset($candidate->values['logo']) && ! $record->hasMedia(MediaCollection::Logo->value),
        ]));
    }

    /**
     * @param  Closure(TregEndpoint, array<string, mixed>, string): ?array<array-key, mixed>  $call
     * @return array<array-key, mixed>|null
     */
    private function find(Closure $call, string $domain): ?array
    {
        return $call(TregEndpoint::GetLeadsCompany, ['domain' => $domain], $domain)
            ?? $call(TregEndpoint::Crawl4AiCompany, ['domain' => $domain], $domain);
    }

    /**
     * @param  array<array-key, mixed>  $page
     * @param  array<array-key, mixed>  $found
     */
    private function candidate(?string $url, array $page, array $found, string $source): Candidate
    {
        $known = static fn (mixed $value): bool => $value !== null && $value !== [];
        $data = array_filter($page, $known) + array_filter($found, $known);
        $name = is_string($data['name'] ?? null) ? $data['name'] : null;
        $fields = array_map(static fn (EnrichmentField $field): string => $field->value, EnrichmentField::of(EnrichmentKind::CompaniesProfile));

        return new Candidate(
            id: (string) Str::uuid(),
            values: array_filter(['linkedin' => $url, 'name' => $name, 'logo' => $page['logo_url'] ?? null], is_string(...)),
            profile: array_filter(['name' => $name], is_string(...)),
            evidence: [['key' => $source]],
            fields: array_intersect_key($data, array_flip($fields)),
        );
    }

    private function recheck(Enrichment $row, Company $company): void
    {
        $actor = $row->requested_by === null ? null : User::query()->find($row->requested_by);
        throw_unless($actor && EnrichmentAccess::offered($actor, $row->workspace_id), DomainException::class, 'forbidden');
        $fresh = Company::query()->whereKey($company->getKey())->first();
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

    private function domain(Company $company): ?string
    {
        $public = $this->domains->skippedHosts($company->workspace_id);
        $own = fn (?string $host): bool => $host !== null && $public->doesntContain($host) && ! $this->shared($host);

        // The full host is checked first, because sites.google.com reduces to google.com.
        foreach (array_map(Company::domainFrom(...), $this->values($company, CompanyField::DOMAINS)) as $host) {
            $domain = $own($host) ? $this->suffixes->registrableDomain((string) $host) : null;
            if ($own($domain)) {
                return $domain;
            }
        }

        return null;
    }

    private function shared(string $host): bool
    {
        return $this->suffixes->isPrivateSuffixHost($host) || array_any(
            (array) config('enrichment.shared_hosts'),
            fn (mixed $root): bool => $host === $root || str_ends_with($host, ".{$root}") || $root === $this->suffixes->registrableLabel($host).'.*',
        );
    }

    private function labelled(Company $company, Candidate $candidate): bool
    {
        $name = mb_strtolower(trim($company->name));
        $hosts = ($candidate->evidence[0]['key'] ?? null) === 'domain'
            ? array_filter([$this->domain($company)])
            : array_filter(array_map(Company::domainFrom(...), $this->values($company, CompanyField::DOMAINS)));

        return array_any(
            $hosts,
            fn (string $host): bool => $name === $host || $name === ($this->suffixes->registrableLabel($host) ?? Str::before($host, '.')),
        );
    }

    private function attribute(Company $company, CompanyField $field): ?CustomAttribute
    {
        $attribute = $company->customAttributes()->active()->where('code', $field->value)->where('type', $field->getFieldType())->first();

        return $attribute instanceof CustomAttribute ? $attribute : null;
    }

    /** @return list<string> */
    private function values(Company $company, CompanyField $field): array
    {
        $company->loadMissing('customAttributeValues.customAttribute');
        $attribute = $company->customAttributeValues->pluck('customAttribute')->first(
            static fn (mixed $attribute): bool => $attribute instanceof CustomAttribute && $attribute->active
                && $attribute->code === $field->value && $attribute->type === $field->getFieldType(),
        );

        return array_values(array_filter(Arr::wrap($attribute instanceof CustomAttribute ? $company->getCustomAttributeValue($attribute) : null), is_string(...)));
    }
}
