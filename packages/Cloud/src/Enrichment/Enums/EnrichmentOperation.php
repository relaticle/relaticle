<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Enrichment\Enums;

use Illuminate\Validation\Rule;

enum EnrichmentOperation
{
    case Request;
    case Run;
    case Get;
    case Apply;
    case Dismiss;

    /** @return array<string, list<string|object>> */
    public function rules(): array
    {
        $id = ['required', 'string', 'uuid'];

        return match ($this) {
            self::Request => [
                'kind' => ['required', 'string', Rule::enum(EnrichmentKind::class)],
                'record_id' => ['required', 'string', 'ulid'],
            ],
            self::Apply => ['id' => $id, 'suggestion_id' => $id],
            self::Run, self::Get, self::Dismiss => ['id' => $id],
        };
    }
}
