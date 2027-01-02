<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Actions;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;
use Relaticle\Sequences\Models\Enrollment;

final readonly class RecordContact
{
    public const string EVENT = 'contacted';

    /** @var list<string> the run states a conversation can end */
    public const array FROM = ['waiting', 'open', 'paused', 'failed'];

    public function __construct(private ChangeEnrollment $change, private CloseReminder $close, private CancelRunMail $cancel) {}

    public function execute(User $user, Enrollment $enrollment, CarbonImmutable $at, string $requestId, ?int $revision = null): void
    {
        if ($at->isFuture()) {
            throw ValidationException::withMessages(['date' => __('sequences::work.actual')]);
        }
        // The conversation ends the run wherever it is, also when it moved to another step in the meantime.
        $this->change->execute($user, $enrollment, null, $requestId, self::EVENT, function (Enrollment $row, User $actor): void {
            if (! in_array($row->run->state, self::FROM, true)) {
                throw ValidationException::withMessages(['stale' => __('sequences::work.stale')]);
            }
            $this->close->execute($actor, $row, false);
            $this->cancel->execute($row->run);
            $row->end(self::EVENT);
        }, $revision, attemptedAt: $at);
    }
}
