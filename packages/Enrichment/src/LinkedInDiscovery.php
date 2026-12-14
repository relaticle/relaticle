<?php

declare(strict_types=1);

namespace Relaticle\Enrichment;

use Closure;
use Normalizer;
use Relaticle\Enrichment\Data\LinkedInSuggestion;
use UnexpectedValueException;

final readonly class LinkedInDiscovery
{
    /**
     * @param  Closure(string, array<string, string>): ?array<array-key, mixed>  $call
     * @return list<LinkedInSuggestion>
     */
    public function suggest(string $email, ?string $name, ?string $company, Closure $call): array
    {
        throw_if(trim($email) === '', UnexpectedValueException::class);

        $company = $company === null ? null : $this->url($company, 'company');

        foreach (['lite', 'standard'] as $mode) {
            $profile = $call('descovo.people.identity.resolve', ['email' => $email, 'mode' => $mode]);

            if ($profile !== null) {
                return [$this->rank($profile, $name, $company, null)['suggestion']];
            }
        }

        if ($name === null || $this->nameTokens($name) === null) {
            return [];
        }

        $params = ['search' => $name, 'page' => '1'];
        $unfiltered = $this->shortlist($call('harvestapi.linkedin.profile.search', $params), 3);
        $filtered = $company === null ? [] : $this->shortlist($call('harvestapi.linkedin.profile.search', $params + ['currentCompany' => $company]), 1);

        $ranked = [];

        foreach (array_unique([...$filtered, ...$unfiltered]) as $url) {
            $profile = $call('harvestapi.linkedin.user.profile', ['url' => $url]);

            if ($profile !== null) {
                $ranked[] = $this->rank($profile, $name, $company, $url);
            }
        }

        usort($ranked, static fn (array $a, array $b): int => $b['score'] <=> $a['score']);

        return array_column(array_slice($ranked, 0, 3), 'suggestion');
    }

    /**
     * @param  array<array-key, mixed>|null  $urls
     * @return list<string>
     */
    private function shortlist(?array $urls, int $limit): array
    {
        if ($urls === null) {
            return [];
        }

        throw_if($urls === [] || ! array_is_list($urls), UnexpectedValueException::class);

        return array_map(fn (mixed $url): string => $this->url($url, 'in'), array_slice($urls, 0, $limit));
    }

    /**
     * @param  array<array-key, mixed>  $profile
     * @return array{score: int, suggestion: LinkedInSuggestion}
     */
    private function rank(array $profile, ?string $name, ?string $company, ?string $requestedUrl): array
    {
        $url = $this->url($profile['url'] ?? null, 'in');

        throw_if($requestedUrl !== null && $url !== $requestedUrl, UnexpectedValueException::class);

        $score = 0;
        $evidence = $requestedUrl === null ? [__('enrichment::enrichment.evidence.email')] : [];
        $profileName = $this->text($profile['name'] ?? null);
        $expected = $this->nameTokens($name);

        if ($expected !== null) {
            $actual = $this->nameTokens($profileName);
            $score += (int) ($actual === $expected);
            $evidence[] = match (true) {
                $actual === null => __('enrichment::enrichment.evidence.name_missing'),
                $actual === $expected => __('enrichment::enrichment.evidence.name_match'),
                default => __('enrichment::enrichment.evidence.name_conflict'),
            };
        }

        $current = isset($profile['company_url']) ? $this->url($profile['company_url'], 'company') : null;
        $past = $this->pastCompanies($profile['past_companies'] ?? []);

        if ($company !== null) {
            $score += $current === $company || array_key_exists($company, $past) ? 2 : 0;
            $evidence[] = match (true) {
                $current === $company => __('enrichment::enrichment.evidence.company_current'),
                isset($past[$company]) => __('enrichment::enrichment.evidence.company_former', ['company' => $past[$company]]),
                array_key_exists($company, $past) => __('enrichment::enrichment.evidence.company_former_unnamed'),
                default => __('enrichment::enrichment.evidence.company_none'),
            };
        }

        return ['score' => $score, 'suggestion' => new LinkedInSuggestion(
            url: $url,
            name: $profileName,
            title: $this->text($profile['title'] ?? null),
            company: $this->text($profile['company'] ?? null),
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

            $url = $this->url($company['url'] ?? null, 'company');
            $past[$url] = $this->text($company['name'] ?? null);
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
        throw_unless(is_string($value), UnexpectedValueException::class);
        throw_unless(preg_match("~\Ahttps?://(?:www\.)?linkedin\.com/{$path}/([^/?#]+)/?(?:[?#][^\s\x00-\x1f]*)?\z~i", $value, $matches), UnexpectedValueException::class);

        $identifier = rawurldecode($matches[1]);

        throw_unless(preg_match('/\A[\p{L}\p{N}][\p{L}\p{N}\p{M}-]*\z/u', $identifier), UnexpectedValueException::class);

        return "https://www.linkedin.com/{$path}/".rawurlencode(mb_convert_case($identifier, MB_CASE_FOLD, 'UTF-8'));
    }
}
