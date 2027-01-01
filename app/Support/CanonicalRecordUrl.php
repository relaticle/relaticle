<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\CrmEntity;
use App\Models\Workspace;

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
 * opens the record's form: `?task=<id>` and `?note=<id>`.
 * Links from before version 3.26 name a note in `tableActionRecord`, so both forms are read.
 */
final readonly class CanonicalRecordUrl
{
    public function build(CrmEntity $entity, string $recordId, Workspace $workspace): string
    {
        return $this->isModalManaged($entity)
            ? $this->recordsUrl($entity, $workspace, [$entity->value => $recordId])
            : route("app.{$entity->relationName()}.view", [$workspace, $recordId]);
    }

    /**
     * The first page of a record type. React sends every change of its records below this address.
     *
     * @param  array<string, mixed>  $query
     */
    public function recordsUrl(CrmEntity $entity, Workspace $workspace, array $query = []): string
    {
        return route("app.{$entity->relationName()}.index", [$workspace, ...$query]);
    }

    /**
     * @param  array<string, mixed>  $query
     */
    public function listPageUrl(CrmEntity $entity, Workspace $workspace, array $query = []): string
    {
        return $entity === CrmEntity::Note ? route('app.notes.list', [$workspace, ...$query]) : $this->recordsUrl($entity, $workspace, $query);
    }

    /**
     * @param  array<string, mixed>  $query
     */
    public function boardPageUrl(CrmEntity $entity, Workspace $workspace, array $query = []): string
    {
        return route("app.{$entity->relationName()}.board", [$workspace, ...$query]);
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

        // Past the workspace: [{workspace}, {segment}, {record?}]
        $segment = $segments[1] ?? null;
        $entity = array_find(CrmEntity::cases(), static fn (CrmEntity $entity): bool => $entity->relationName() === $segment);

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

    private function isModalManaged(CrmEntity $entity): bool
    {
        return match ($entity) {
            CrmEntity::Task, CrmEntity::Note => true,
            CrmEntity::Company, CrmEntity::People, CrmEntity::Opportunity => false,
        };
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
