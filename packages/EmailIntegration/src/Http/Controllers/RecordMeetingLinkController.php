<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Http\Controllers;

use App\Domain\Records\Support\RecordTable;
use App\Enums\CrmEntity;
use App\Models\User;
use App\Web\Records\Enums\RecordPage;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Relaticle\EmailIntegration\Actions\LinkMeetingToRecordAction;
use Relaticle\EmailIntegration\Actions\UnlinkMeetingFromRecordAction;
use Relaticle\EmailIntegration\Models\Meeting;
use Relaticle\EmailIntegration\Queries\RecordMeetingsQuery;

final readonly class RecordMeetingLinkController
{
    public function __construct(
        private RecordTable $table,
        private RecordMeetingsQuery $meetings,
    ) {}

    public function store(#[RouteParameter('records')] RecordPage $records, Request $request, #[RouteParameter('record')] string $record, #[RouteParameter('meeting')] string $meeting, #[CurrentUser] User $user, LinkMeetingToRecordAction $link): JsonResponse
    {
        $link->execute($user, $this->meeting($records, $user, $record, $meeting), $this->record($request));

        return response()->json(['status' => 'success', 'title' => __('filament/relation-managers/meetings.notifications.linked.title')]);
    }

    public function destroy(#[RouteParameter('records')] RecordPage $records, Request $request, #[RouteParameter('record')] string $record, #[RouteParameter('meeting')] string $meeting, #[CurrentUser] User $user, UnlinkMeetingFromRecordAction $unlink): JsonResponse
    {
        $unlink->execute($user, $this->meeting($records, $user, $record, $meeting), $this->record($request));

        return response()->json(['status' => 'success', 'title' => __('filament/relation-managers/meetings.notifications.unlinked.title')]);
    }

    private function meeting(RecordPage $records, User $user, string $record, string $id): Meeting
    {
        Gate::authorize('viewAny', Meeting::class);

        return $this->meetings->for($user, $this->table->record($records, $record))->findOrFail($id);
    }

    private function record(Request $request): Model
    {
        $request->validate(['entity' => ['required', Rule::enum(CrmEntity::class)->only(CrmEntity::linkable())], 'id' => ['required', 'string']]);

        return CrmEntity::from($request->string('entity')->toString())->model()::query()
            ->whereBelongsTo($this->table->workspace())
            ->findOrFail($request->string('id')->toString());
    }
}
