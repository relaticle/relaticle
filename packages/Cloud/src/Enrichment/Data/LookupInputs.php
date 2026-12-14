<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Enrichment\Data;

use Illuminate\Support\Facades\Crypt;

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
        $key = hash_hkdf('sha256', Crypt::getKey(), 32, 'relaticle.linkedin.review.v1');

        return hash_hmac('sha256', json_encode($this, JSON_THROW_ON_ERROR), $key);
    }
}
