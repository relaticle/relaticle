<?php

declare(strict_types=1);

namespace Relaticle\Chat\Http\Controllers;

use App\Enums\SavedViewType;
use App\Models\Company;
use App\Models\Note;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\Scopes\WorkspaceScope;
use App\Models\Task;
use App\Models\User;
use App\Web\Frame\Controllers\NoticeController;
use App\Web\Frame\Enums\Notice;
use App\Web\Frame\Middleware\ServeReactPages;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Relaticle\Chat\Enums\PendingActionOperation;
use Relaticle\Chat\Enums\PendingActionStatus;
use Relaticle\Chat\Models\PendingAction;
use Relaticle\Chat\Support\RecordChipRenderer;
use Relaticle\Chat\Support\RecordReferenceResolver;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * The permanent adapter behind `/r/{type}/{id}` links cited in chat transcripts.
 * The path shape is frozen public surface: it never changes and never moves
 * hosts. A renamed type slug gets a permanent alias mapped back to its model
 * here, and a new reference kind gets a new type segment rather than a new
 * scheme.
 *
 * `RecordReferenceResolver::urlFor()` builds panel URLs for the five CRM types
 * in CHIP_TYPES with no database query, so on its own it would happily return a URL
 * for a record belonging to another workspace or one that does not exist at all.
 * The ownership check for those five types therefore lives here, before the
 * redirect: the record is fetched and workspace membership is required. Both the
 * missing and the foreign-workspace case 404 identically, so the response can never
 * be used to probe whether a record exists in a tenant the caller does not
 * belong to. The URL is then built against the record's OWN workspace, not the
 * caller's current workspace, so a citation to a record in a non-current (but
 * still accessible) workspace lands on that workspace's panel.
 *
 * A record can also be soft-deleted after a chat transcript cited it: the
 * lookup is `withTrashed()` and, for a workspace member, a trashed record renders
 * a friendly "this record no longer exists" page (410, the state it describes)
 * instead of redirecting. The
 * workspace-membership check still runs BEFORE the trashed check, so a foreign
 * caller 404s whether the record is live, trashed, or absent. Trashed state
 * is only ever revealed to someone who could already see the record.
 *
 * `custom_attribute` is not in CHIP_TYPES and skips this fetch-then-check step: custom
 * fields have no `workspace_id` column (they are tenant-scoped by `tenant_id`), and
 * `RecordReferenceResolver::customAttributeUrl()` already runs its own
 * tenant-scoped query and returns null for a foreign or missing field, so it
 * is safe to resolve directly against the caller's current workspace.
 *
 * `workspace_invitations` is the same shape as `custom_attribute`: no per-record route,
 * so every id resolves to the same destination (the Members page) against the
 * caller's own current workspace, with no record fetch at all.
 *
 * `table_view` and `board_view` resolve only to a view of that layout the caller owns in their
 * current workspace, so another member's view 404s like a missing one.
 */
final readonly class RecordRedirectController
{
    private const string CUSTOM_ATTRIBUTE_TYPE = 'custom_attribute';

    private const string WORKSPACE_INVITATION_TYPE = 'workspace_invitations';

    public function __invoke(Request $request, RecordReferenceResolver $resolver, string $type, string $id): SymfonyResponse
    {
        if (in_array($type, [self::CUSTOM_ATTRIBUTE_TYPE, self::WORKSPACE_INVITATION_TYPE], true) || RecordChipRenderer::savedViewLayout($type) instanceof SavedViewType) {
            $url = $resolver->urlFor($type, $id);

            abort_if($url === null, 404);

            return redirect($url);
        }

        /** @var class-string<Company|People|Opportunity|Task|Note>|null $modelClass */
        $modelClass = in_array($type, RecordReferenceResolver::CHIP_TYPES, true)
            ? Relation::getMorphedModel($type)
            : null;

        abort_if($modelClass === null, 404);

        /** @var User $user */
        $user = $request->user();

        $record = $this->find($modelClass, $id) ?? $this->createdByProposal($user, $modelClass, $type, $id);

        abort_if($record === null, 404);

        abort_unless($user->belongsToWorkspaceId($record->workspace_id), 404);

        if ($record->trashed()) {
            return resolve(ServeReactPages::class)->handle(
                $request,
                static fn (): Response => response()->view('chat::record-gone', status: Response::HTTP_GONE),
                NoticeController::class,
                'show',
                given: ['notice' => Notice::RecordGone, 'status' => Response::HTTP_GONE],
            );
        }

        $url = $resolver->urlFor($type, (string) $record->getKey(), $record->workspace);

        abort_if($url === null, 404);

        return redirect($url);
    }

    /** @param  class-string<Company|People|Opportunity|Task|Note>  $modelClass */
    private function find(string $modelClass, string $id): Company|People|Opportunity|Task|Note|null
    {
        return $modelClass::query()->withoutGlobalScope(WorkspaceScope::class)->withTrashed()->find($id);
    }

    /** @param  class-string<Company|People|Opportunity|Task|Note>  $modelClass */
    private function createdByProposal(User $user, string $modelClass, string $type, string $proposalId): Company|People|Opportunity|Task|Note|null
    {
        $created = PendingAction::query()
            ->whereKey($proposalId)
            ->where('user_id', $user->getKey())
            ->where('operation', PendingActionOperation::Create)
            ->where('status', PendingActionStatus::Approved)
            ->where('entity_type', $type)
            ->first()
            ?->createdRecordIds() ?? [];

        return count($created) === 1 ? $this->find($modelClass, $created[0]) : null;
    }
}
