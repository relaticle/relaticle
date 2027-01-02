<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Actions;

use App\Enums\CreationSource;
use App\Models\User;
use App\Support\CurrentSource;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Relaticle\Sequences\Data\AutomationHold;
use Relaticle\Sequences\Exceptions\ExecutionRefused;
use Relaticle\Sequences\Models\Enrollment;

final readonly class ConfirmRecordChange
{
    public function __construct(private ChangeEnrollment $change, private ApplyRecordStep $apply) {}

    // Bound to the values the review showed: a value that changed again refuses the confirmation.
    public function execute(User $user, Enrollment $enrollment, string $stepId, string $seen): void
    {
        abort_unless(CurrentSource::get() === CreationSource::WEB && $enrollment->owner_id === $user->id, 403);

        $this->change->execute($user, $enrollment, $stepId, "confirm-change:$stepId:$seen", 'change_confirmed', function (Enrollment $row, User $actor) use ($stepId, $seen): void {
            abort_unless($row->owner_id === $actor->id, 403);
            if ($row->automationHold() !== AutomationHold::CHANGE_CONFLICT) {
                throw ValidationException::withMessages(['change' => __('sequences::record.confirm_stale')]);
            }
            try {
                $this->apply->execute($actor, $row, $stepId, $seen);
            } catch (ExecutionRefused $refused) {
                throw ValidationException::withMessages(['change' => __($refused->reason === AutomationHold::CHANGE_CONFLICT
                    ? 'sequences::record.confirm_stale' : "sequences::authority.$refused->reason")]);
            } catch (AuthorizationException) {
                throw ValidationException::withMessages(['change' => __('sequences::work.hold')]);
            }
        });
    }
}
