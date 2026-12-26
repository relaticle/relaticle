<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Actions;

use App\Models\User;
use Illuminate\Validation\ValidationException;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Models\SequenceSuppression;

final readonly class OptOutRun
{
    public function __construct(private ChangeEnrollment $change, private SuppressAddress $suppress, private LockAddress $address, private LockAddressRuns $runs) {}

    public function execute(User $user, Enrollment $enrollment, string $stepId, string $requestId, ?int $revision = null): void
    {
        $this->address->execute($enrollment->workspace_id, $enrollment->address, function () use ($user, $enrollment, $stepId, $requestId, $revision): void {
            $this->runs->execute($enrollment->workspace_id, array_filter([$enrollment->address]), runs: false);
            $this->change->execute($user, $enrollment, $stepId, $requestId, 'opted_out', function (Enrollment $row, User $actor): void {
                if ($row->address === null) {
                    throw ValidationException::withMessages(['address' => __('sequences::work.no_address')]);
                }
                $this->suppress->execute($actor->currentWorkspace, $row->address, SequenceSuppression::OPTED_OUT, "run:$row->run_id", $actor->id);
            }, $revision);
        });
    }
}
