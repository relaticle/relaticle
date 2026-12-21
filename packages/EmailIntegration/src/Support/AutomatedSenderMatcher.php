<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Support;

/**
 * Detects machine-sent addresses (no-reply@, notice@, bounce@, …) and machine hosts
 * (calendar rooms, BCC logging, unsubscribe and reply routing) so email sync doesn't
 * auto-create a Company or Person for mail with no real contact behind it.
 *
 * Existing-record matching/linking is unaffected: this only gates *creation*.
 */
final readonly class AutomatedSenderMatcher
{
    public function __construct(private PublicSuffixList $suffixes) {}

    public function matches(string $emailAddress): bool
    {
        $localPart = mb_strtolower((string) strstr($emailAddress, '@', true));

        if ($localPart === '') {
            return false;
        }

        return $this->matchesLocalPart($localPart)
            || $this->matchesHost(mb_strtolower(trim(substr((string) strrchr($emailAddress, '@'), 1), '.')));
    }

    private function matchesLocalPart(string $localPart): bool
    {
        /** @var list<string> $patterns */
        $patterns = (array) config('email-integration.automated_local_parts', []);

        // ponytail: substring match (mirrors EmailClassifier). A rare real local-part
        // that contains a pattern would be skipped; tighten to token match if it bites.
        return array_any($patterns, fn (string $pattern): bool => str_contains($localPart, mb_strtolower($pattern)));
    }

    private function matchesHost(string $host): bool
    {
        /** @var list<string> $hosts */
        $hosts = (array) config('email-integration.automated_hosts', []);

        if (array_any($hosts, fn (string $automated): bool => $host === $automated || str_ends_with($host, '.'.$automated))) {
            return true;
        }

        $registrable = $this->suffixes->registrableDomain($host);

        if ($registrable === null || $registrable === $host) {
            return false;
        }

        /** @var list<string> $labels */
        $labels = (array) config('email-integration.automated_subdomain_labels', []);

        return in_array(explode('.', $host)[0], $labels, true);
    }
}
