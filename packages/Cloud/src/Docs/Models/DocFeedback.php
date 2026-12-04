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
 * @property string $path
 * @property string $locale
 * @property bool $helpful
 * @property string|null $comment
 * @property CarbonImmutable $created_at
 */
#[Table('doc_feedback')]
#[Fillable(['path', 'locale', 'helpful', 'comment'])]
final class DocFeedback extends Model
{
    use MassPrunable;

    public const null UPDATED_AT = null;

    private const int RETENTION_DAYS = 90;

    /** @return Builder<self> */
    public function prunable(): Builder
    {
        return self::query()->where('created_at', '<', now()->subDays(self::RETENTION_DAYS));
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'helpful' => 'boolean',
        ];
    }
}
