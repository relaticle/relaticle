<?php

declare(strict_types=1);

namespace Relaticle\Enrichment\Enums;

enum TregEndpoint: string
{
    case GetLeadsPerson = 'getleadsio.people.enrich.from_email';
    case DescovoIdentity = 'descovo.people.identity.resolve';
    case SerperSearch = 'serper.web.search';
    case HarvestProfile = 'harvestapi.linkedin.user.profile.main';
    case GetLeadsCompany = 'getleadsio.companies.enrich';
    case Crawl4AiCompany = 'crawl4ai.companies.enrich';
    case HarvestCompany = 'harvestapi.linkedin.company.profile';
    case PilotHarvestSearch = 'harvestapi.linkedin.profile.search';
    case PilotHarvestProfile = 'harvestapi.linkedin.user.profile';

    public function method(): string
    {
        return match ($this) {
            self::GetLeadsPerson, self::DescovoIdentity, self::SerperSearch => 'POST',
            self::HarvestProfile, self::GetLeadsCompany, self::Crawl4AiCompany, self::HarvestCompany,
            self::PilotHarvestSearch, self::PilotHarvestProfile => 'GET',
        };
    }

    /** @param array<string, string> $params */
    public function ceilingMicro(array $params = []): int
    {
        return match ($this) {
            self::GetLeadsPerson => 855,
            self::DescovoIdentity => ($params['mode'] ?? null) === 'lite' ? 19800 : 39600,
            self::SerperSearch => 1000,
            self::HarvestProfile, self::HarvestCompany, self::PilotHarvestSearch => 4000,
            self::GetLeadsCompany => 900,
            self::Crawl4AiCompany => 740,
            self::PilotHarvestProfile => 6400,
        };
    }

    public function recipient(): string
    {
        return match ($this) {
            self::GetLeadsPerson, self::GetLeadsCompany => 'GetLeads via Treg',
            self::DescovoIdentity => 'Descovo via Treg',
            self::SerperSearch => 'Serper via Treg',
            self::Crawl4AiCompany => 'Crawl4AI via Treg',
            self::HarvestProfile, self::HarvestCompany, self::PilotHarvestSearch, self::PilotHarvestProfile => 'HarvestAPI via Treg',
        };
    }

    public function url(): string
    {
        return "https://treg.to/call/{$this->value}";
    }

    /** @return list<string> */
    public static function allowList(): array
    {
        return [
            'https://treg.to/orgs/'.config('enrichment.treg.org').'/settings',
            ...array_map(
                static fn (self $endpoint): string => $endpoint->method() === 'GET' ? $endpoint->url().'?*' : $endpoint->url(),
                self::cases(),
            ),
        ];
    }
}
