<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Actions;

use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Relaticle\Sequences\Models\Enrollment;

final readonly class StopRun
{
    public function __construct(private ChangeEnrollment $change, private CloseReminder $close, private CancelRunMail $cancel) {}

    public function execute(User $user, Enrollment $enrollment, string $reason, string $requestId): void
    {
        Validator::make(['reason' => $reason], ['reason' => ['required', 'max:255']])->validate();
        // A concurrent completion may have moved this run on to a different step.
        $this->change->execute($user, $enrollment, null, $requestId, 'stopped', function (Enrollment $row, User $actor): void {
            $this->close->execute($actor, $row, false);
            $this->cancel->execute($row->run);
            $row->end('stopped');
        }, detail: trim($reason));
    }
}
