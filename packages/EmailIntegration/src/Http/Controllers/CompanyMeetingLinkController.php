<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Http\Controllers;

use App\Enums\CrmEntity;
use App\Models\User;
use App\Services\Companies\CompaniesTable;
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

final readonly class CompanyMeetingLinkController
{
    public function __construct(
        private CompaniesTable $table,
        private RecordMeetingsQuery $meetings,
    ) {}

    public function store(Request $request, #[RouteParameter('company')] string $company, #[RouteParameter('meeting')] string $meeting, #[CurrentUser] User $user, LinkMeetingToRecordAction $link): JsonResponse
    {
        $link->execute($user, $this->meeting($user, $company, $meeting), $this->record($request));

        return response()->json(['status' => 'success', 'title' => __('filament/relation-managers/meetings.notifications.linked.title')]);
    }

    public function destroy(Request $request, #[RouteParameter('company')] string $company, #[RouteParameter('meeting')] string $meeting, #[CurrentUser] User $user, UnlinkMeetingFromRecordAction $unlink): JsonResponse
    {
        $unlink->execute($user, $this->meeting($user, $company, $meeting), $this->record($request));

        return response()->json(['status' => 'success', 'title' => __('filament/relation-managers/meetings.notifications.unlinked.title')]);
    }

    private function meeting(User $user, string $company, string $id): Meeting
    {
        Gate::authorize('viewAny', Meeting::class);

        return $this->meetings->for($user, $this->table->company($company))->findOrFail($id);
    }

    private function record(Request $request): Model
    {
        $request->validate(['entity' => ['required', Rule::enum(CrmEntity::class)->only(CrmEntity::linkable())], 'id' => ['required', 'string']]);

        return CrmEntity::from($request->string('entity')->toString())->model()::query()
            ->whereBelongsTo($this->table->workspace())
            ->findOrFail($request->string('id')->toString());
    }
}
