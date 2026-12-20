<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Support;

use App\Models\Company;
use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Support\Str;
use Relaticle\EmailIntegration\Models\PublicEmailDomain;

/**
 * Single source of truth for resolving an email/attendee domain to an existing
 * Company via the workspace's "domains" custom attribute. Shared by the email and meeting
 * link actions (fast path) and the system auto-create action (locked re-check),
 * so the matching semantics never drift between them.
 *
 * Identity is the full host: accounts.printtest.com and ideas.printtest.com
 * are distinct companies. A www. prefix on the same host is not. Parent
 * domains are not a match (cap.so does not own send.cap.so).
 */
final readonly class CompanyDomainMatcher
{
    public function __construct(private PublicSuffixList $suffixes) {}

    /**
     * Find the first Company in the workspace whose "domains" custom attribute contains
     * the given host as a complete host token. Returns null when no company
     * owns the domain.
     */
    public function firstMatching(string $domain, string $workspaceId): ?Company
    {
        $host = $this->host($domain);

        return Company::query()->where('workspace_id', $workspaceId)
            ->whereHas('customAttributeValues', fn (Builder $valueQuery) => $valueQuery
                ->whereHas('customAttribute', fn (Builder $fieldQuery) => $fieldQuery->where('code', 'domains'))
                ->whereRaw('json_value::text ~* ?', [$this->matchPattern($host)])
            )
            ->first();
    }

    /**
     * Lowercase host with a single leading www. stripped. The create lock and
     * stored domain both use this so www.cap.so and cap.so collide, while
     * send.cap.so does not.
     */
    public function host(string $domain): string
    {
        $domain = Str::lower(trim($domain, '.'));

        if (Str::before($domain, '.') !== 'www') {
            return $domain;
        }

        return Str::after($domain, '.');
    }

    /**
     * Build a POSIX regex matching the host as a complete hostname inside the
     * JSON-encoded domains array. Allows a www. prefix, scheme, and path.
     * Does not treat a leading "." as a boundary, so a parent like "cap.so"
     * cannot collide with "send.cap.so", and "acme.co" cannot collide with
     * "acme.com.au". Sender-controlled LIKE wildcards are quoted.
     */
    public function matchPattern(string $domain): string
    {
        return '(^|["/])(www\.)?'.preg_quote($this->host($domain)).'(["/:]|$)';
    }

    public function skippedHosts(string $workspaceId): SkippedHosts
    {
        $configDomains = collect((array) config('email-integration.public_domains', []))
            ->map(fn (mixed $d): string => strtolower($this->host((string) $d)));

        $workspaceDomains = PublicEmailDomain::query()->where('workspace_id', $workspaceId)
            ->pluck('domain')
            ->map(fn (mixed $d): string => strtolower($this->host((string) $d)));

        /** @var list<string> $providerLabels */
        $providerLabels = array_map(strtolower(...), (array) config('email-integration.public_domain_labels', []));

        return new SkippedHosts($configDomains->merge($workspaceDomains)->unique()->values(), $providerLabels, $this->suffixes);
    }
}
