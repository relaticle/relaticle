<?php

declare(strict_types=1);

namespace Relaticle\Enrichment\Data;

use Illuminate\Support\Facades\Crypt;
use SensitiveParameter;

final readonly class LookupInputs
{
    /** @param list<string> $emails */
    public function __construct(
        public string $personId,
        public array $emails,
        public ?string $linkedin,
        public ?string $name,
        public ?string $company,
        public ?string $domain,
    ) {}

    public function fingerprint(): string
    {
        return $this->keyed(Crypt::getKey());
    }

    public function matches(?string $fingerprint): bool
    {
        // A fingerprint stored under a rotated application key still has to match.
        return $fingerprint !== null && array_any(
            Crypt::getAllKeys(),
            fn (string $key): bool => hash_equals($this->keyed($key), $fingerprint),
        );
    }

    private function keyed(#[SensitiveParameter] string $appKey): string
    {
        $key = hash_hkdf('sha256', $appKey, 32, 'relaticle.linkedin.review.v1');

        return hash_hmac('sha256', json_encode($this, JSON_THROW_ON_ERROR), $key);
    }
}
