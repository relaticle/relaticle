<?php

declare(strict_types=1);

namespace App\Enums;

enum CredentialStatus: string
{
    case Live = 'live';
    case Revoked = 'revoked';
    case Expired = 'expired';
    case Ungranted = 'ungranted';
}
