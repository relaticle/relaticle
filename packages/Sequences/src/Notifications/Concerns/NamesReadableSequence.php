<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Notifications\Concerns;

use App\Models\Notification as NotificationRow;
use App\Models\User;
use Relaticle\Sequences\Enums\SequenceAccess;
use Relaticle\Sequences\Models\Sequence;

trait NamesReadableSequence
{
    /** @return list<string> */
    public static function presentingRelations(): array
    {
        return ['members'];
    }

    // Access can be taken away after the alert was sent, so it is read when the alert is shown.
    /** @phpstan-assert-if-true Sequence $row->subject */
    private static function readable(NotificationRow $row): bool
    {
        $user = auth()->user();

        return $row->subject instanceof Sequence && $user instanceof User && $row->subject->accessFor($user)->covers(SequenceAccess::View);
    }
}
