<?php

declare(strict_types=1);

namespace App\Domain\Auth\Enums;

/**
 * Why nobody may sign up here right now. Analytics counts each case by its value.
 */
enum SignupRefusal: string
{
    case Tor = 'tor';
    case Ceiling = 'ceiling';
    case ExistingAccount = 'existing_account';
}
