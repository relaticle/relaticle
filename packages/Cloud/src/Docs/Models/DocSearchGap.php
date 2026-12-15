<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Docs\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $query
 * @property string $source
 * @property string $locale
 * @property CarbonImmutable $created_at
 */
#[Table('doc_search_gaps')]
#[Fillable(['query', 'source', 'locale'])]
final class DocSearchGap extends Model
{
    use MassPrunable;

    public const null UPDATED_AT = null;

    public const array SOURCES = ['rela', 'mcp', 'site'];

    public const int RETENTION_DAYS = 90;

    /** @return Builder<self> */
    public function prunable(): Builder
    {
        return self::query()->where('created_at', '<', now()->subDays(self::RETENTION_DAYS));
    }
}
