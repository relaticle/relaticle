<?php

declare(strict_types=1);

namespace App\Domain\Auth\Data;

use App\Domain\Auth\Enums\SignInStep;
use App\Enums\SocialiteProvider;

final readonly class SignInMethod
{
    public function __construct(
        public SignInStep $step,
        public bool $hasPassword = false,
        public ?SocialiteProvider $provider = null,
    ) {}
}
