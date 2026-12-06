<?php

declare(strict_types=1);

namespace Relaticle\Cloud\SelfHosted\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $instance_id
 * @property CarbonImmutable $date
 * @property string $version
 */
#[Table(timestamps: false)]
#[Unguarded]
final class SelfHostedPing extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'date' => 'date',
        ];
    }
}
