<?php

declare(strict_types=1);

namespace Relaticle\Chat\Support;

use App\Enums\CrmEntity;
use App\Enums\SavedViewType;
use App\Filament\Pages\Workspace\CustomAttributes;
use App\Filament\Pages\Workspace\Members;
use App\Filament\Resources\CompanyResource;
use App\Filament\Resources\NoteResource;
use App\Filament\Resources\OpportunityResource;
use App\Filament\Resources\PeopleResource;
use App\Filament\Resources\TaskResource;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\Note;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\SavedView;
use App\Models\Scopes\WorkspaceScope;
use App\Models\Task;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CanonicalRecordUrl;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use Relaticle\Chat\Enums\ProposalEntity;
use Relaticle\Sequences\Filament\SequenceLinks;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Models\Sequence;
use Throwable;

final readonly class RecordReferenceResolver
{
    /**
     * Entity types the render-time chip sweep will style as chips, and the
     * only types `referenceUrl()` is ever asked for. Every other type
     * (e.g. custom_attribute, which has no per-record route) is reached through
     * `urlFor()`'s absolute panel URL instead.
     *
     * Public because it is the list both render pipelines are held to: every
     * type here needs an icon in `RecordChipRenderer` and in the matching JS
     * map, and ChipRenderingTest asserts exactly that.
     *
     * @var list<string>
     */
    public const array CHIP_TYPES = ['company', 'people', 'opportunity', 'task', 'note'];

    /**
     * @param  array<int|string, mixed>  $ids
     * @return list<array{id: string, type: string, url: string, label: string|null}>
     */
    public function resolveMany(string $entityType, array $ids): array
    {
        $refs = [];

        foreach (array_slice($ids, 0, 10) as $id) {
            if (! is_string($id) && ! is_int($id)) {
                continue;
            }

            $ref = $this->resolve($entityType, (string) $id);

            if ($ref !== null) {
                $refs[] = $ref;
            }
        }

        return $refs;
    }

    /**
     * @return array{id: string, type: string, url: string, label: string|null}|null
     */
    public function resolve(string $entityType, string $recordId): ?array
    {
        $url = $this->urlFor($entityType, $recordId);

        if ($url === null) {
            return null;
        }

        return [
            'id' => $recordId,
            'type' => $entityType,
            'url' => $url,
            'label' => $this->resolveLabel($entityType, $recordId),
        ];
    }

    /**
     * The URL a chat tool payload cites for a record: the short
     * `/r/{type}/{id}` redirect, rendered as a styled chip later. Every caller
     * is constrained to CHIP_TYPES.
     */
    public function referenceUrl(string $entityType, string $recordId): string
    {
        return "/r/{$entityType}/{$recordId}";
    }

    /**
     * @param  Workspace|null  $workspace  The tenant to build the panel URL against. Defaults to the
     *                                     authenticated user's current workspace. Pass the record's own workspace
     *                                     explicitly when the caller already resolved a specific record
     *                                     (e.g. the `/r/{type}/{id}` redirect) so a citation for a record
     *                                     in a non-current workspace still lands on that workspace's panel.
     */
    public function urlFor(string $entityType, string $recordId, ?Workspace $workspace = null): ?string
    {
        $authUser = auth()->user();

        if (! $authUser instanceof User) {
            return null;
        }

        $workspace ??= $authUser->currentWorkspace;

        if ($workspace === null) {
            return null;
        }

        $entity = CrmEntity::tryFrom($entityType);

        if ($entity instanceof CrmEntity) {
            return resolve(CanonicalRecordUrl::class)->build($entity, $recordId, $workspace);
        }

        try {
            return match ($entityType) {
                // Custom attribute definitions have no per-record route. The management page
                // is the destination, deep-linked to the tab the field lives on.
                'custom_attribute' => $this->customAttributeUrl($recordId, $workspace),
                // Workspace invitations have no per-record view either. The pending invitation
                // lives in the Members page's list, so every invitation resolves there
                // regardless of id.
                'workspace_invitations' => Members::getUrl(panel: 'app', tenant: $workspace),
                'sequence', 'sequence_publications', 'sequence_enablings', 'sequence_disablings', 'sequence_copies', 'sequence_archivings', 'sequence_restorings' => resolve(SequenceLinks::class)->review($authUser, $recordId),
                'sequence_enrollments', 'sequence_run_updates' => resolve(SequenceLinks::class)->run($authUser, $recordId),
                default => $this->savedViewUrl($authUser, $entityType, $recordId, $workspace),
            };
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * The entity's Filament list page: where a display block's `open_url`
     * sends the user when a list tool page has more rows than it returned.
     * Tier 1 only (the unfiltered list), not the chat call's own filters:
     * mapping a chat filter to a Filament table filter, including custom
     * fields, is deferred. Restricted to CHIP_TYPES; every other citation type
     * (e.g. custom_attribute) has no standalone list page.
     *
     * @param  Workspace|null  $workspace  The tenant to build the panel URL against. Defaults to the
     *                                     authenticated user's current workspace, mirroring urlFor().
     */
    public function indexUrlFor(string $entityType, ?Workspace $workspace = null): ?string
    {
        $authUser = auth()->user();

        if (! $authUser instanceof User) {
            return null;
        }

        $workspace ??= $authUser->currentWorkspace;

        if ($workspace === null) {
            return null;
        }

        try {
            return match ($entityType) {
                'company' => CompanyResource::getUrl('index', panel: 'app', tenant: $workspace),
                'people' => PeopleResource::getUrl('index', panel: 'app', tenant: $workspace),
                'opportunity' => OpportunityResource::getUrl('index', panel: 'app', tenant: $workspace),
                'task' => TaskResource::getUrl('index', panel: 'app', tenant: $workspace),
                'note' => NoteResource::getUrl('index', panel: 'app', tenant: $workspace),
                default => null,
            };
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * The custom-attributes management page, focused on the tab owning this field.
     * Scoped explicitly to the workspace and past every global scope: this also runs on
     * conversation reload and for deactivated fields, where neither the ambient
     * custom-attributes tenant context nor the activable scope can be relied on.
     */
    private function customAttributeUrl(string $recordId, Workspace $workspace): ?string
    {
        $entityType = CustomAttribute::query()
            ->withoutGlobalScopes()
            ->whereKey($recordId)
            ->where('tenant_id', $workspace->getKey())
            ->value('entity_type');

        if (! is_string($entityType) || $entityType === '') {
            return null;
        }

        return CustomAttributes::getUrl(panel: 'app', tenant: $workspace).'?'.http_build_query([
            'currentEntityType' => $entityType,
        ]);
    }

    private function savedViewUrl(User $user, string $type, string $recordId, Workspace $workspace): ?string
    {
        $view = $this->ownSavedView($user, $type, $recordId, $workspace);
        $index = $view instanceof SavedView ? $this->indexUrlFor($view->entity->value, $workspace) : null;

        return $index === null ? null : $index.'?'.http_build_query(['view' => $view->getKey()]);
    }

    private function ownSavedView(User $user, string $type, string $recordId, Workspace $workspace): ?SavedView
    {
        // A proposal names the entity, saved_view. A link names the layout, and must match it.
        $layout = RecordChipRenderer::savedViewLayout($type);

        if (! Str::isUlid($recordId) || ($type !== ProposalEntity::SavedView->value && ! $layout instanceof SavedViewType)) {
            return null;
        }

        return SavedView::query()
            ->withoutGlobalScope(WorkspaceScope::class)
            ->where('workspace_id', $workspace->getKey())
            ->whereBelongsTo($user)
            ->when($layout, fn (Builder $query, SavedViewType $layout): Builder => $query->where('type', $layout))
            ->find($recordId);
    }

    private function enrollmentLabel(User $user, string $recordId): ?string
    {
        $enrollment = Enrollment::query()->visibleTo($user)->with('target')->find($recordId);
        $entity = CrmEntity::tryFrom((string) $enrollment?->target_type);
        $label = $entity instanceof CrmEntity ? $enrollment?->target?->getAttribute($entity->titleColumn()) : null;

        return is_string($label) ? $label : null;
    }

    private function resolveLabel(string $entityType, string $recordId): ?string
    {
        // A label is the cheapest cross-tenant disclosure a foreign id can buy, so the explicit
        // workspace_id predicate is the guard, whatever workspace is bound.
        $authUser = auth()->user();

        if (! $authUser instanceof User) {
            return null;
        }

        $workspace = $authUser->currentWorkspace;

        if (! $workspace instanceof Workspace) {
            return null;
        }

        $workspaceId = $workspace->getKey();

        try {
            $label = match ($entityType) {
                'custom_attribute' => CustomAttribute::query()
                    ->withoutGlobalScopes()
                    ->where('tenant_id', $workspaceId)
                    ->whereKey($recordId)
                    ->value('name'),
                'company' => Company::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $workspaceId)->whereKey($recordId)->value('name'),
                'people' => People::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $workspaceId)->whereKey($recordId)->value('name'),
                'opportunity' => Opportunity::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $workspaceId)->whereKey($recordId)->value('name'),
                'task' => Task::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $workspaceId)->whereKey($recordId)->value('title'),
                'note' => Note::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $workspaceId)->whereKey($recordId)->value('title'),
                'sequence', 'sequence_publications', 'sequence_enablings', 'sequence_disablings', 'sequence_copies', 'sequence_archivings', 'sequence_restorings' => $authUser->can('viewAny', Sequence::class) ? Sequence::query()->visibleTo($authUser)->whereKey($recordId)->value('name') : null,
                'sequence_enrollments', 'sequence_run_updates' => $this->enrollmentLabel($authUser, $recordId),
                default => $this->ownSavedView($authUser, $entityType, $recordId, $workspace)?->name,
            };
        } catch (Throwable) {
            return null;
        }

        return is_string($label) && $label !== '' ? $label : null;
    }
}
