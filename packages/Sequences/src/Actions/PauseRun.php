<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Actions;

use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Relaticle\Sequences\Models\Enrollment;

final readonly class PauseRun
{
    public function __construct(private ChangeEnrollment $change, private LockAddress $address, private CancelRunMail $cancel) {}

    public function execute(User $user, Enrollment $enrollment, string $stepId, string $reason, string $requestId, ?int $revision = null): void
    {
        Validator::make(['reason' => $reason], ['reason' => ['required', 'max:255']])->validate();
        $this->address->execute($enrollment->workspace_id, $enrollment->address, fn () => $this->change->execute($user, $enrollment, $stepId, $requestId, 'paused', function (Enrollment $row): void {
            if (! in_array($row->run->state, ['waiting', 'open'], true)) {
                throw ValidationException::withMessages(['stale' => __('sequences::work.stale')]);
            }
            $this->cancel->execute($row->run);
            $row->run->transition('paused');
        }, $revision, trim($reason)));
    }
}
