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
use Relaticle\Enrichment\Enums\TregEndpoint;
use UnexpectedValueException;

final readonly class PeopleLinkedInSearch
{
    private const int PROFILES_PER_SEARCH = 3;

    public function __construct(private PublicSuffixList $suffixes) {}

    /**
     * @param  Closure(TregEndpoint, array<string, mixed>, string): ?array<array-key, mixed>  $call
     * @param  Closure(string): bool  $withheld
     * @return list<Candidate>
     */
    public function candidates(LookupInputs $inputs, ?string $name, ?string $employer, Closure $call, Closure $withheld): array
    {
        if ($inputs->linkedin !== null) {
            $profile = $withheld($inputs->linkedin) ? null : $this->fetch($call, $inputs->linkedin);

            return $profile === null ? [] : [$this->rank($profile, 'link', $name, $employer)['candidate']];
        }

        foreach ($inputs->emails as $email) {
            $found = $this->byEmail($call, $email);
            if ($found === null) {
                continue;
            }

            $url = $this->url($found['url'] ?? null, 'in');
            $profile = $withheld($url) ? null : $this->profile($call, $url);
            $known = array_filter($profile ?? [], static fn (mixed $value): bool => $value !== null);

            return [$this->rank($known + $found, 'email', $name, $employer)['candidate']];
        }

        return $this->byName($inputs, $employer, $call, $withheld);
    }

    public function normalize(mixed $value, string $path = 'in'): ?string
    {
        if (! is_string($value) || ! preg_match("~\Ahttps?://(?:www\.)?linkedin\.com/{$path}/([^/?#]+)/?(?:[?#][^\s\x00-\x1f]*)?\z~i", $value, $matches)) {
            return null;
        }

        $identifier = rawurldecode($matches[1]);
        if (! preg_match('/\A[\p{L}\p{N}][\p{L}\p{N}\p{M}-]*\z/u', $identifier)) {
            return null;
        }

        return "https://www.linkedin.com/{$path}/".rawurlencode(mb_convert_case($identifier, MB_CASE_FOLD, 'UTF-8'));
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

        // A quoted label with a middle name returned nothing in a benchmark, so only the name is quoted.
        $label = $inputs->company ?? ($inputs->domain === null ? null : $this->suffixes->registrableLabel($inputs->domain));
        $query = trim('site:linkedin.com/in "'.str_replace('"', '', $inputs->name).'" '.$label);
        $found = $call(TregEndpoint::SerperSearch, ['q' => $query, 'gl' => 'us', 'hl' => 'en'], '') ?? [];
        $urls = array_filter(
            array_map(fn (mixed $url): ?string => $this->normalize($url), $found),
            static fn (?string $url): bool => $url !== null && ! $withheld($url),
        );

        $ranked = [];
        foreach (array_slice(array_values(array_unique($urls)), 0, self::PROFILES_PER_SEARCH) as $url) {
            $profile = $this->profile($call, $url);
            if ($profile !== null) {
                $ranked[] = $this->rank($profile, 'search', $inputs->name, $employer);
            }
        }

        usort($ranked, static fn (array $a, array $b): int => $b['score'] <=> $a['score']);

        return array_column($ranked, 'candidate');
    }

    /**
     * @param  Closure(TregEndpoint, array<string, mixed>, string): ?array<array-key, mixed>  $call
     * @return array<array-key, mixed>|null
     */
    private function profile(Closure $call, string $url): ?array
    {
        try {
            return $this->fetch($call, $url);
        } catch (DomainException $error) {
            throw_unless($error->getMessage() === 'restricted', $error);

            return null;
        }
    }

    /**
     * @param  Closure(TregEndpoint, array<string, mixed>, string): ?array<array-key, mixed>  $call
     * @return array<array-key, mixed>|null
     */
    private function fetch(Closure $call, string $url): ?array
    {
        $profile = $call(TregEndpoint::HarvestProfile, ['main' => 'true', 'url' => $url], $url);
        throw_if($profile !== null && $this->url($profile['url'] ?? null, 'in') !== $url, UnexpectedValueException::class);

        return $profile;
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

        $current = isset($profile['company_url']) ? $this->url($profile['company_url'], 'company') : null;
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

        return ['score' => $score, 'candidate' => new Candidate(
            id: (string) Str::uuid(),
            values: ['linkedin' => $this->url($profile['url'] ?? null, 'in')],
            profile: array_filter([
                'name' => $profileName,
                'title' => $this->text($profile['title'] ?? null),
                'company' => $this->text($profile['company'] ?? null),
            ], is_string(...)),
            evidence: $evidence,
        )];
    }

    /** @return array<string, string|null> */
    private function pastCompanies(mixed $companies): array
    {
        throw_if(! is_array($companies) || ! array_is_list($companies), UnexpectedValueException::class);
        $past = [];
        foreach ($companies as $company) {
            throw_unless(is_array($company), UnexpectedValueException::class);
            $past[$this->url($company['url'] ?? null, 'company')] = $this->text($company['name'] ?? null);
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

    private function url(mixed $value, string $path): string
    {
        return $this->normalize($value, $path) ?? throw new UnexpectedValueException;
    }
}
