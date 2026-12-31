<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Data;

use Relaticle\EmailIntegration\Enums\EmailBlocklistType;

/**
 * Email addresses and domains a member typed to hide them, as they are stored.
 */
final readonly class NewAddresses
{
    /**
     * @param  array<int, string|null>  $emails
     * @param  array<int, string|null>  $domains
     */
    public function __construct(private array $emails, private array $domains, public bool $withSubdomains = false) {}

    /**
     * @return list<array{type: EmailBlocklistType, value: string}>
     */
    public function rows(): array
    {
        return [...$this->of(EmailBlocklistType::EMAIL, $this->emails), ...$this->of(EmailBlocklistType::DOMAIN, $this->domains)];
    }

    /**
     * @param  array<int, string|null>  $typed
     * @return list<array{type: EmailBlocklistType, value: string}>
     */
    private function of(EmailBlocklistType $type, array $typed): array
    {
        $values = array_unique(array_filter(array_map(static fn (?string $value): string => strtolower(trim((string) $value)), $typed)));

        return array_values(array_map(static fn (string $value): array => ['type' => $type, 'value' => $value], $values));
    }
}
