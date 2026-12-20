<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Wording;

use App\Models\User;
use Relaticle\Sequences\Contracts\WordingAssistant;
use Relaticle\Sequences\Data\WordingRequest;

final readonly class NoWordingAssistant implements WordingAssistant
{
    public function availability(User $user): string
    {
        return self::UNAVAILABLE;
    }

    public function request(WordingRequest $request): string
    {
        return self::UNAVAILABLE;
    }
}
