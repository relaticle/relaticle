<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Enrichment\Data;

final readonly class LookupInputs
{
    public function __construct(
        public string $participant,
        public string $evidence,
        public string $email,
        public ?string $name,
        public ?string $company,
        public string $destination,
    ) {}

    public function fingerprint(): string
    {
        return hash_hmac('sha256', json_encode($this, JSON_THROW_ON_ERROR), config('app.key'));
    }
}
