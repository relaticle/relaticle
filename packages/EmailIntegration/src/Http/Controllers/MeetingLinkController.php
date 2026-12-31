<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Http\Controllers;

use App\Attributes\ActiveWorkspace;
use App\Enums\CrmEntity;
use App\Models\User;
use App\Models\Workspace;
use App\Web\Records\Enums\RecordPage;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Relaticle\EmailIntegration\Actions\LinkMeetingToRecordAction;
use Relaticle\EmailIntegration\Actions\UnlinkMeetingFromRecordAction;
use Relaticle\EmailIntegration\Queries\OpenedMeetingQuery;

final readonly class MeetingLinkController
{
    public function __construct(private OpenedMeetingQuery $meetings) {}

    public function store(#[RouteParameter('records')] ?RecordPage $records, Request $request, #[RouteParameter('record')] ?string $record, #[RouteParameter('meeting')] string $meeting, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, LinkMeetingToRecordAction $link): JsonResponse
    {
        $link->execute($user, $this->meetings->find($user, $workspace, $records?->entity(), $record, $meeting), $this->record($workspace, $request));

        return response()->json(['status' => 'success', 'title' => __('filament/relation-managers/meetings.notifications.linked.title')]);
    }

    public function destroy(#[RouteParameter('records')] ?RecordPage $records, Request $request, #[RouteParameter('record')] ?string $record, #[RouteParameter('meeting')] string $meeting, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, UnlinkMeetingFromRecordAction $unlink): JsonResponse
    {
        $unlink->execute($user, $this->meetings->find($user, $workspace, $records?->entity(), $record, $meeting), $this->record($workspace, $request));

        return response()->json(['status' => 'success', 'title' => __('filament/relation-managers/meetings.notifications.unlinked.title')]);
    }

    private function record(Workspace $workspace, Request $request): Model
    {
        $request->validate(['entity' => ['required', Rule::enum(CrmEntity::class)->only(CrmEntity::linkable())], 'id' => ['required', 'string']]);

        return CrmEntity::from($request->string('entity')->toString())->model()::query()
            ->whereBelongsTo($workspace)
            ->findOrFail($request->string('id')->toString());
    }
}
