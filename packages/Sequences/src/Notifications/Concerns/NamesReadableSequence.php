<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Notifications\Concerns;

use App\Enums\CrmEntity;
use App\Models\Notification as NotificationRow;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CanonicalRecordUrl;
use Relaticle\Sequences\Enums\SequenceAccess;
use Relaticle\Sequences\Models\Enrollment;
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

    /** @return array<string, string> */
    private static function runFacts(Enrollment $run): array
    {
        return ['enrollment_id' => $run->id, 'target_type' => $run->target_type, 'target_id' => $run->target_id];
    }

    // The owner of a run keeps its card on the record, also when the sequence itself is hidden from them.
    private static function recordUrl(NotificationRow $row): ?string
    {
        $entity = CrmEntity::tryFrom((string) data_get($row->data, 'target_type'));

        return $entity instanceof CrmEntity && $row->workspace instanceof Workspace
            ? resolve(CanonicalRecordUrl::class)->build($entity, (string) data_get($row->data, 'target_id'), $row->workspace)
            : null;
    }
}
