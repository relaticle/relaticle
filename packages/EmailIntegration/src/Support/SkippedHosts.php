<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Support;

use Illuminate\Support\Collection;

/**
 * The hosts a workspace never treats as a company: the configured public domains, the
 * workspace's own exclusions, and any host registered under a consumer mail provider's label
 * at whatever suffix (yahoo.se, hotmail.de, outlook.com.sa, gmail.co).
 */
final readonly class SkippedHosts
{
    /**
     * @param  Collection<int, lowercase-string>  $hosts
     * @param  list<string>  $providerLabels
     */
    public function __construct(
        private Collection $hosts,
        private array $providerLabels,
        private PublicSuffixList $suffixes,
    ) {}

    public function contains(string $host): bool
    {
        $host = strtolower($host);

        return $this->hosts->contains($host)
            || in_array($this->suffixes->registrableLabel($host), $this->providerLabels, true);
    }

    public function doesntContain(string $host): bool
    {
        return ! $this->contains($host);
    }
}
