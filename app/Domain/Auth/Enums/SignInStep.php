<?php

declare(strict_types=1);

namespace App\Domain\Auth\Enums;

/**
 * What the sign-in page asks for once it knows the address.
 */
enum SignInStep: string
{
    case Password = 'password';
    case Signup = 'signup';
    case Passkey = 'passkey';
    case Social = 'social';
}
