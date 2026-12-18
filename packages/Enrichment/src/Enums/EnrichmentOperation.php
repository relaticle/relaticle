<?php

declare(strict_types=1);

namespace Relaticle\Enrichment\Enums;

use Illuminate\Validation\Rule;
use Relaticle\Enrichment\Actions\RequestEnrichments;
use Relaticle\Enrichment\Queries\EnrichmentsQuery;

enum EnrichmentOperation
{
    case Request;
    case Run;
    case Get;
    case List;
    case Apply;
    case Dismiss;

    /** @return array<string, list<string|object>> */
    public function rules(): array
    {
        $list = ['required', 'array', 'list', 'min:1', 'max:'.RequestEnrichments::MAX_ITEMS];
        $id = ['required', 'string', 'ulid'];

        return match ($this) {
            self::Request => [
                'kind' => ['required', 'string', Rule::enum(EnrichmentKind::class)->only(EnrichmentKind::lookups())],
                'record_ids' => $list,
                'record_ids.*' => [...$id, 'distinct'],
            ],
            self::Run => [
                'ids' => $list,
                'ids.*' => [...$id, 'distinct'],
                'again' => ['sometimes', 'boolean'],
            ],
            self::Dismiss => ['ids' => $list, 'ids.*' => [...$id, 'distinct']],
            self::Apply => [
                'items' => $list,
                'items.*' => ['required', 'array:id,candidate_id,fields,company'],
                'items.*.id' => [...$id, 'distinct'],
                'items.*.candidate_id' => ['sometimes', 'string', 'uuid'],
                'items.*.fields' => ['sometimes', 'array', 'list', 'min:1'],
                'items.*.fields.*' => ['required', 'string', 'distinct', Rule::in(EnrichmentKind::targets())],
                'items.*.company' => ['sometimes', 'array:action,id'],
                'items.*.company.action' => ['required_with:items.*.company', 'string', Rule::in(['create', 'link', 'none'])],
                'items.*.company.id' => ['required_if:items.*.company.action,link', 'prohibited_unless:items.*.company.action,link', 'string', 'ulid'],
            ],
            self::Get => ['id' => $id],
            self::List => [
                'status' => ['sometimes', 'string', Rule::enum(EnrichmentStatus::class)],
                'kind' => ['sometimes', 'string', Rule::enum(EnrichmentKind::class)->only(EnrichmentKind::lookups())],
                'per_page' => ['sometimes', 'integer', 'min:1', 'max:'.EnrichmentsQuery::MAX_PER_PAGE],
                'page' => ['sometimes', 'integer', 'min:1'],
            ],
        };
    }
}
