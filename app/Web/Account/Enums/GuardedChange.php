<?php

declare(strict_types=1);

namespace App\Web\Account\Enums;

use App\Support\EmailAddress;

/**
 * What a member proves their identity for.
 */
enum GuardedChange: string
{
    case SetPassword = 'set_password';
    case ChangeEmail = 'change_email';
    case AddPasskey = 'add_passkey';
    case DeletePasskey = 'delete_passkey';
    case LinkAccount = 'link_account';
    case UnlinkAccount = 'unlink_provider';
    case EnableMfa = 'enable_mfa';
    case DisableMfa = 'disable_mfa';
    case ShowRecoveryCodes = 'show_recovery_codes';
    case RegenerateRecoveryCodes = 'regenerate_recovery_codes';
    case EndSessions = 'end_sessions';
    case DeleteAccount = 'delete_account';

    /**
     * The grant the write spends, or null where it only asks for a recent proof.
     *
     * @return array{string, ?string}|null
     */
    public function grant(?string $target): ?array
    {
        return match ($this) {
            self::SetPassword, self::AddPasskey, self::DeleteAccount => [$this->value, null],
            self::DeletePasskey, self::UnlinkAccount => [$this->value, $target],
            self::ChangeEmail => [$this->value, EmailAddress::canonicalize((string) $target)],
            self::EnableMfa => ['manage_mfa', 'enable'],
            self::DisableMfa => ['manage_mfa', 'disable'],
            self::ShowRecoveryCodes, self::RegenerateRecoveryCodes => ['manage_mfa', $this->value],
            self::LinkAccount, self::EndSessions => null,
        };
    }

    public static function ofGrant(string $operation, ?string $target): ?self
    {
        return array_find(self::cases(), static fn (self $change): bool => $change->grant($target) === [$operation, $target]);
    }

    /**
     * Whether its dialog opens again after a trip to Google or Microsoft. The fields of the page are empty by then.
     */
    public function opensAgain(): bool
    {
        return ! in_array($this, [self::SetPassword, self::ChangeEmail], true);
    }
}
