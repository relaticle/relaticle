<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Actions;

use App\Models\User;
use Relaticle\EmailIntegration\Data\ComposerNotice;
use Relaticle\EmailIntegration\Enums\EmailStatus;
use Relaticle\EmailIntegration\Models\Email;
use RuntimeException;

final readonly class UndoQueuedSend
{
    public function __construct(private CancelQueuedEmailAction $cancel) {}

    public function execute(User $user, string $emailId): ComposerNotice
    {
        $email = Email::query()->whereKey($emailId)->where('user_id', $user->getKey())->first();

        if (! $email instanceof Email) {
            return ComposerNotice::emailNotFound();
        }

        try {
            $this->cancel->execute($email);
        } catch (RuntimeException) {
            return $email->refresh()->status === EmailStatus::CANCELLED ? ComposerNotice::sendCancelled() : ComposerNotice::tooLateToCancel();
        }

        return ComposerNotice::sendCancelled();
    }
}
