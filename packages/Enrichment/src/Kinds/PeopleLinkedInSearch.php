<?php

declare(strict_types=1);

namespace Relaticle\Enrichment\Kinds;

use Closure;
use DomainException;
use Illuminate\Support\Str;
use Normalizer;
use Relaticle\EmailIntegration\Support\PublicSuffixList;
use Relaticle\Enrichment\Data\Candidate;
use Relaticle\Enrichment\Data\LookupInputs;
use Relaticle\Enrichment\Enums\EnrichmentField;
use Relaticle\Enrichment\Enums\TregEndpoint;
use Relaticle\Enrichment\Exceptions\CeilingReached;
use Relaticle\Enrichment\LinkedInUrl;
use UnexpectedValueException;

final readonly class PeopleLinkedInSearch
{
    private const int PROFILES_PER_SEARCH = 3;

    private const string NOT_A_LABEL = '/[^\p{L}\p{N} &.-]+|(?<![\p{L}\p{N}])-|-(?![\p{L}\p{N}])/u';

    /**
     * @param  Closure(TregEndpoint, array<string, mixed>, string): ?array<array-key, mixed>  $call
     * @param  Closure(string): bool  $withheld
     * @return list<Candidate>
     */
    public function candidates(LookupInputs $inputs, ?string $name, ?string $employer, Closure $call, Closure $withheld): array
    {
        if ($inputs->linkedin !== null) {
            $profile = $withheld($inputs->linkedin) ? null : $this->fetch($call, $inputs->linkedin);
            $answered = LinkedInUrl::profile($profile['url'] ?? null);
            if ($profile === null || ($answered !== null && $withheld($answered))) {
                return [];
            }

            // A renamed profile answers under its new address, and the saved link is never rewritten.
            $source = $answered === null || $answered === $inputs->linkedin ? 'link' : 'link_renamed';

            return [$this->rank(['url' => $inputs->linkedin] + $profile, $source, $name, $employer)['candidate']];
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

            return [$this->rank($known + $found, $profile === null ? 'finder' : 'email', $name, $employer)['candidate']];
        }

        return $this->byName($inputs, $employer, $call, $withheld);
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
     * @param  Closure(string): bool  $withheld
     * @return list<Candidate>
     */
    private function byName(LookupInputs $inputs, ?string $employer, Closure $call, Closure $withheld): array
    {
        if ($inputs->name === null || $this->nameTokens($inputs->name) === null) {
            return [];
        }

        $found = $call(TregEndpoint::SerperSearch, ['q' => $this->query($inputs), 'gl' => 'us', 'hl' => 'en'], '') ?? [];
        $urls = array_filter(
            array_map(LinkedInUrl::profile(...), $found),
            static fn (?string $url): bool => $url !== null && ! $withheld($url),
        );

        $ranked = [];
        foreach (array_slice(array_values(array_unique($urls)), 0, self::PROFILES_PER_SEARCH) as $url) {
            try {
                $profile = $this->profile($call, $url);
            } catch (CeilingReached $stop) {
                throw_if($ranked === [], $stop);
                break;
            }

            if ($profile !== null) {
                $ranked[] = $this->rank($profile, 'search', $inputs->name, $employer);
            }
        }

        usort($ranked, static fn (array $a, array $b): int => $b['score'] <=> $a['score']);

        return array_column($ranked, 'candidate');
    }

    private function query(LookupInputs $inputs): string
    {
        $label = $inputs->company ?? ($inputs->domain === null ? null : resolve(PublicSuffixList::class)->registrableLabel($inputs->domain));
        $name = Str::squish((string) preg_replace('/["\x{201C}-\x{201F}]+/u', '', (string) $inputs->name));

        // A quoted label with a middle name returned nothing in a benchmark, so only the name is quoted.
        return trim("site:linkedin.com/in \"{$name}\" ".Str::squish((string) preg_replace(self::NOT_A_LABEL, ' ', (string) $label)));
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

    /**
     * @param  array<array-key, mixed>  $profile
     * @return array{score: int, candidate: Candidate}
     */
    private function rank(array $profile, string $source, ?string $name, ?string $employer): array
    {
        $score = 0;
        $evidence = $source === 'search' ? [] : [['key' => $source]];
        $profileName = $this->text($profile['name'] ?? null);
        $expected = $this->nameTokens($name);
        if ($expected !== null) {
            $actual = $this->nameTokens($profileName);
            $score += (int) ($actual === $expected);
            $evidence[] = ['key' => match (true) {
                $actual === null => 'name_missing',
                $actual === $expected => 'name_match',
                default => 'name_conflict',
            }];
        }

        $current = LinkedInUrl::company($profile['company_url'] ?? null);
        $past = $this->pastCompanies($profile['past_companies'] ?? []);
        if ($employer !== null) {
            $score += $current === $employer || array_key_exists($employer, $past) ? 2 : 0;
            $evidence[] = match (true) {
                $current === $employer => ['key' => 'company_current'],
                isset($past[$employer]) => ['key' => 'company_former', 'company' => $past[$employer]],
                array_key_exists($employer, $past) => ['key' => 'company_former_unnamed'],
                default => ['key' => 'company_none'],
            };
        }

        $title = $this->text($profile['title'] ?? null);
        $company = $this->text($profile['company'] ?? null);

        return ['score' => $score, 'candidate' => new Candidate(
            id: (string) Str::uuid(),
            values: array_filter([
                'linkedin' => LinkedInUrl::profile($profile['url'] ?? null) ?? throw new UnexpectedValueException,
                'photo' => $this->text($profile['photo_url'] ?? null),
                'job_title' => $title,
                'name' => $profileName,
            ], is_string(...)),
            profile: array_filter(['name' => $profileName, 'title' => $title, 'company' => $company], is_string(...)),
            evidence: $evidence,
            fields: $this->fields($profile, $company),
        )];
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

    /** @return array<string, string|null> */
    private function pastCompanies(mixed $companies): array
    {
        throw_if(! is_array($companies) || ! array_is_list($companies), UnexpectedValueException::class);
        $past = [];
        foreach ($companies as $company) {
            throw_unless(is_array($company), UnexpectedValueException::class);
            $url = LinkedInUrl::company($company['url'] ?? null);
            if ($url !== null) {
                $past[$url] = $this->text($company['name'] ?? null);
            }
        }

        return $past;
    }

    private function text(mixed $value): ?string
    {
        throw_if($value !== null && (! is_string($value) || ! mb_check_encoding($value, 'UTF-8')), UnexpectedValueException::class);

        return $value === null || trim($value) === '' ? null : trim($value);
    }

    /** @return array{string, string}|null */
    private function nameTokens(?string $name): ?array
    {
        $normalized = Normalizer::normalize(mb_convert_case($name ?? '', MB_CASE_FOLD, 'UTF-8'), Normalizer::NFKD);
        $plain = preg_replace('/\p{M}+/u', '', $normalized ?: '');
        preg_match_all('/[\p{L}\p{N}]+/u', $plain ?? '', $tokens);

        return count($tokens[0]) < 2 ? null : [$tokens[0][0], array_last($tokens[0])];
    }
}
