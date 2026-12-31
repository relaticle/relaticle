<?php

declare(strict_types=1);

namespace App\Domain\Auth\Exceptions;

use App\Domain\Auth\Enums\SignupRefusal;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

final class SignupRefused extends ValidationException
{
    public static function because(SignupRefusal $refusal, string $message): self
    {
        return self::withMessages([$refusal->value => $message]);
    }

    public function refusal(): SignupRefusal
    {
        return SignupRefusal::from((string) array_key_first($this->errors()));
    }

    public function reason(): string
    {
        return (string) Arr::first(Arr::flatten($this->errors()));
    }
}
