<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Actions;

use Illuminate\Support\Facades\DB;
use Relaticle\EmailIntegration\Contracts\LinkedMail;
use Relaticle\EmailIntegration\Enums\EmailBatchStatus;
use Relaticle\EmailIntegration\Enums\EmailStatus;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Models\EmailBatch;
use RuntimeException;

final readonly class RetryFailedEmailAction
{
    public function __construct(private LinkedMail $linked) {}

    public function execute(Email $email): Email
    {
        return $this->linked->changing((string) $email->getKey(), EmailStatus::QUEUED, fn (): Email => DB::transaction(function () use ($email): Email {
            /** @var Email $lockedEmail */
            $lockedEmail = Email::query()->lockForUpdate()->findOrFail($email->getKey());

            if ($lockedEmail->status !== EmailStatus::FAILED) {
                throw new RuntimeException("Only failed emails can be retried. Status is {$lockedEmail->status->value}.");
            }

            // Keep `attempts` intact (a failed email has attempted >= 1). Zeroing it
            // would make EmailSendingService treat the next send as a first attempt and
            // skip the provider-side reconciliation lookup, re-delivering an email that
            // a prior attempt already handed to the provider before crashing.
            $lockedEmail->forceFill([
                'status' => EmailStatus::QUEUED,
                'last_error' => null,
                'scheduled_for' => now(),
                'oauth_client_id' => null,
                'personal_access_token_id' => null,
            ])->save();

            if ($lockedEmail->batch_id !== null) {
                EmailBatch::query()->whereKey($lockedEmail->batch_id)->update(['status' => EmailBatchStatus::Sending]);
            }

            return $lockedEmail->refresh();
        }));
    }
}
