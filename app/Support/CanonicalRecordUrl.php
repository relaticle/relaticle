<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\CrmEntity;
use App\Filament\Resources\CompanyResource;
use App\Filament\Resources\NoteResource;
use App\Filament\Resources\OpportunityResource;
use App\Filament\Resources\PeopleResource;
use App\Filament\Resources\TaskResource;
use App\Models\Workspace;
use App\Web\Records\Enums\RecordPage;
use Filament\Actions\EditAction;
use Filament\Resources\Resource as FilamentResource;
use Throwable;

/**
 * Builds and parses the canonical, browser-openable URL for a CRM record.
 *
 * Both directions live here on purpose: the MCP search tool publishes these URLs as
 * citations and the fetch tool has to resolve the same strings back to a record. When
 * the two were written independently they disagreed. Search emitted a tenant-less
 * path that 404s in a browser, and fetch rejected the real URL a user copies from the
 * address bar.
 *
 * Tasks and notes have no per-record page, so their canonical URL is the index deep link that
 * opens the record's modal: `?task=<id>` for tasks, Filament's table-action parameters for notes.
 * React keeps an open note as `?note=<id>`, so both forms are read.
 */
final readonly class CanonicalRecordUrl
{
    public function build(CrmEntity $entity, string $recordId, Workspace $workspace): ?string
    {
        // The match sits outside the try on purpose: catching Throwable there would
        // swallow the UnhandledMatchError a newly added entity raises, turning a
        // missing case into a silently null URL. Only the route lookup is guarded.
        $resource = $this->resource($entity);

        try {
            return $this->routeTo($resource, $entity, $recordId, $workspace);
        } catch (Throwable) {
            return null;
        }
    }

    public function buildOrFail(CrmEntity $entity, string $recordId, Workspace $workspace): string
    {
        return $this->routeTo($this->resource($entity), $entity, $recordId, $workspace);
    }

    /**
     * The first page of a record type. React sends every change of its records below this address.
     *
     * @param  array<string, mixed>  $query
     */
    public function recordsUrl(CrmEntity $entity, Workspace $workspace, array $query = []): string
    {
        return $this->resource($entity)::getUrl('index', $query, panel: 'app', tenant: $workspace);
    }

    /**
     * @param  array<string, mixed>  $query
     */
    public function listPageUrl(CrmEntity $entity, Workspace $workspace, array $query = []): string
    {
        $resource = $this->resource($entity);

        return $resource::getUrl($resource::hasPage('list') ? 'list' : 'index', $query, panel: 'app', tenant: $workspace);
    }

    /**
     * @param  array<string, mixed>  $query
     */
    public function boardPageUrl(CrmEntity $entity, Workspace $workspace, array $query = []): string
    {
        return $this->resource($entity)::getUrl('board', $query, panel: 'app', tenant: $workspace);
    }

    /**
     * The record types React draws, each with its other pages below it.
     *
     * @return list<string>
     */
    public function reactListUrls(Workspace $workspace): array
    {
        return array_map(fn (RecordPage $records): string => $this->recordsUrl($records->entity(), $workspace), RecordPage::cases());
    }

    /**
     * @param  class-string<FilamentResource>  $resource
     */
    private function routeTo(string $resource, CrmEntity $entity, string $recordId, Workspace $workspace): string
    {
        return $this->isModalManaged($entity)
            ? $resource::getUrl('index', $this->modalQuery($entity, $recordId), panel: 'app', tenant: $workspace)
            : $resource::getUrl('view', ['record' => $recordId], panel: 'app', tenant: $workspace);
    }

    /**
     * @return array{entity: CrmEntity, id: string}|null
     */
    public function parse(string $url): ?array
    {
        $path = parse_url($url, PHP_URL_PATH);

        if (! is_string($path)) {
            return null;
        }

        $segments = array_values(array_filter(explode('/', $path), fn (string $s): bool => $s !== ''));

        if (($segments[0] ?? null) === config('app.app_panel_path', 'app')) {
            array_shift($segments);
        }

        // Past the tenant slug: [{tenant}, {segment}, {record?}]
        $segment = $segments[1] ?? null;
        $entity = $segment === null ? null : $this->entityForSegment($segment);

        if (! $entity instanceof CrmEntity) {
            return null;
        }

        if ($this->isModalManaged($entity)) {
            $recordId = $this->queryParam($url, $entity->value) ?? $this->queryParam($url, 'tableActionRecord');

            return $recordId === null ? null : ['entity' => $entity, 'id' => $recordId];
        }

        $recordId = $segments[2] ?? null;

        return is_string($recordId)
            ? ['entity' => $entity, 'id' => $recordId]
            : null;
    }

    private function entityForSegment(string $segment): ?CrmEntity
    {
        foreach (CrmEntity::cases() as $entity) {
            if ($this->segment($entity) === $segment) {
                return $entity;
            }
        }

        return null;
    }

    /** @return class-string<FilamentResource> */
    private function resource(CrmEntity $entity): string
    {
        return match ($entity) {
            CrmEntity::Company => CompanyResource::class,
            CrmEntity::People => PeopleResource::class,
            CrmEntity::Opportunity => OpportunityResource::class,
            CrmEntity::Task => TaskResource::class,
            CrmEntity::Note => NoteResource::class,
        };
    }

    /**
     * Read from the resource rather than restated here, so a resource that sets its
     * own $slug stays parseable by the same class that emitted the URL.
     */
    private function segment(CrmEntity $entity): string
    {
        return $this->resource($entity)::getSlug();
    }

    private function isModalManaged(CrmEntity $entity): bool
    {
        return match ($entity) {
            CrmEntity::Task, CrmEntity::Note => true,
            CrmEntity::Company, CrmEntity::People, CrmEntity::Opportunity => false,
        };
    }

    /**
     * @return array<string, string>
     */
    private function modalQuery(CrmEntity $entity, string $recordId): array
    {
        if ($entity === CrmEntity::Task) {
            return ['task' => $recordId];
        }

        return [
            'tableAction' => EditAction::getDefaultName(),
            'tableActionRecord' => $recordId,
        ];
    }

    private function queryParam(string $url, string $key): ?string
    {
        $query = parse_url($url, PHP_URL_QUERY);

        if (! is_string($query)) {
            return null;
        }

        parse_str($query, $parsed);

        $value = $parsed[$key] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }
}
