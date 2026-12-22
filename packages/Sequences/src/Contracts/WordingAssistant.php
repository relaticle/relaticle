<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Contracts;

use App\Models\User;
use Relaticle\Sequences\Data\WordingRequest;

interface WordingAssistant
{
    public const string READY = 'ready';

    public const string NO_CREDITS = 'no_credits';

    public const string UNAVAILABLE = 'unavailable';

    public const string PENDING = 'pending';

    public const string RATE_LIMITED = 'rate_limited';

    public const string TOO_LONG = 'too_long';

    /** @return self::READY|self::NO_CREDITS|self::UNAVAILABLE */
    public function availability(User $user): string;

    /** @return self::PENDING|self::NO_CREDITS|self::UNAVAILABLE|self::RATE_LIMITED */
    public function request(WordingRequest $request): string;
}
