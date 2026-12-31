<?php

declare(strict_types=1);

namespace App\Web\Account\Support;

use App\Actions\Auth\ConfirmIdentity;
use App\Enums\AuthMethod;
use App\Models\User;
use App\Support\Auth\AuthenticationSession;
use App\Support\Auth\IdentityConfirmation;
use App\Web\Account\Enums\GuardedChange;

/**
 * One proof of identity for one change. The write itself spends the grant.
 */
final readonly class IdentityCheck
{
    /** The page a trip to a provider comes back to, where the old panel names the Livewire component. */
    public const string PAGE = 'react-account';

    public function __construct(private ConfirmIdentity $confirmIdentity) {}

    /**
     * Opens the check, and tells whether the change is proven already.
     */
    public function begin(User $user, GuardedChange $change, ?string $target): bool
    {
        $grant = $change->grant($target);

        if ($grant !== null) {
            return AuthenticationSession::operationProven(AuthenticationSession::startOrKeepOperation($user, ...$grant));
        }

        // A check for one thing never proves what an earlier dialog asked for.
        AuthenticationSession::cancelOperation(AuthenticationSession::pendingOperation()['id'] ?? '');

        return self::isRecentProofEnough($user, $change);
    }

    /**
     * For a change without a grant. The trip of a member who only has Google or Microsoft ends before the dialog opens again.
     */
    public static function isRecentProofEnough(User $user, GuardedChange $change): bool
    {
        $isProviderOnly = ! $user->hasPassword() && ! $user->hasPasskey();

        return ($isProviderOnly || $change === GuardedChange::EndSessions) && IdentityConfirmation::confirmedRecently();
    }

    /**
     * @param  array{password: string, code?: ?string, recovery_code?: ?string}  $proof
     */
    public function confirmWithPassword(User $user, array $proof): void
    {
        $this->confirmIdentity->execute($user, $this->pendingId(), AuthMethod::PASSWORD, array_filter($proof, filled(...)));
    }

    public function rememberForReturn(User $user, GuardedChange $change, ?string $target): void
    {
        if ($change->opensAgain()) {
            AuthenticationSession::rememberResumableAction($user, self::PAGE, $change->value, ['target' => $target], $this->pendingId());
        }
    }

    private function pendingId(): ?string
    {
        return AuthenticationSession::pendingOperation()['id'] ?? null;
    }
}
