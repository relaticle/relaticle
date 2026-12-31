<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Queries;

use App\Domain\Records\Queries\RecordsQuery;
use App\Enums\CrmEntity;
use App\Models\User;
use App\Models\Workspace;
use Relaticle\EmailIntegration\Models\Meeting;
use Relaticle\EmailIntegration\Models\Scopes\VisibleMeetingScope;

/**
 * The meeting a member opens: one of a record, or one of their own on Home.
 */
final readonly class OpenedMeetingQuery
{
    public function __construct(private RecordsQuery $records, private RecordMeetingsQuery $recordMeetings) {}

    public function find(User $user, Workspace $workspace, ?CrmEntity $entity, ?string $record, string $id): Meeting
    {
        abort_unless($user->can('viewAny', Meeting::class), 403);

        $meetings = $entity instanceof CrmEntity && $record !== null
            ? $this->recordMeetings->for($user, $this->records->find($workspace, $entity, $record))
            : Meeting::query()->whereBelongsTo($workspace)->withGlobalScope('visible', VisibleMeetingScope::personal($user));

        return $meetings->findOrFail($id);
    }
}
