<?php

declare(strict_types=1);

namespace Relaticle\Enrichment\Models;

use App\Enums\CreationSource;
use App\Enums\MediaCollection;
use App\Models\Concerns\HasWorkspace;
use App\Models\Scopes\WorkspaceScope;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Factories\EnrichmentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Facades\Date;
use Relaticle\Enrichment\Enums\EnrichmentKind;
use Relaticle\Enrichment\Enums\EnrichmentStatus;
use Relaticle\Enrichment\Enums\TregEndpoint;

/**
 * @property string $id
 * @property string $record_type
 * @property string $record_id
 * @property EnrichmentKind $kind
 * @property string|null $custom_attribute_id
 * @property EnrichmentStatus $status
 * @property CreationSource $source
 * @property string|null $requested_by
 * @property string|null $inputs_fingerprint
 * @property int $attempt
 * @property array<string, mixed>|null $profile
 * @property list<array<string, mixed>>|null $written
 * @property string|null $error
 * @property int $lookups
 * @property int $cost_micro
 * @property CarbonImmutable|null $looked_up_at
 * @property CarbonImmutable|null $reserved_month
 * @property-read Model|null $record
 * @property-read User|null $requester
 */
#[ScopedBy(WorkspaceScope::class)]
#[Fillable([
    'workspace_id', 'record_type', 'record_id', 'kind', 'custom_attribute_id', 'status', 'source', 'requested_by',
    'inputs_fingerprint', 'attempt', 'profile', 'written', 'error', 'lookups', 'cost_micro',
    'looked_up_at', 'reserved_month',
])]
final class Enrichment extends Model
{
    public const int LOST_PHOTO_SECONDS = 3600;

    public const int REFRESH_MONTHS = 6;

    public const array IMAGES = ['photo' => MediaCollection::Avatar, 'logo' => MediaCollection::Logo];

    /** @use HasFactory<EnrichmentFactory> */
    use HasFactory;

    use HasUlids;
    use HasWorkspace;

    protected static function newFactory(): EnrichmentFactory
    {
        return EnrichmentFactory::new();
    }

    /** @return MorphTo<Model, $this> */
    public function record(): MorphTo
    {
        return $this->morphTo();
    }

    /** @return BelongsTo<User, $this> */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /** @return list<array<string, mixed>> */
    public function writtenEntries(): array
    {
        // An image whose download never finished within the hour was lost with its job, so it can be offered again.
        $lost = now()->subSeconds(self::LOST_PHOTO_SECONDS);

        return array_values(array_filter($this->written ?? [], static fn (array $entry): bool => ! isset(self::IMAGES[$entry['target']])
            || $entry['after'] !== null || Date::parse($entry['at'])->isAfter($lost)));
    }

    /** @return list<string> */
    public function writtenTargets(): array
    {
        return array_column($this->writtenEntries(), 'target');
    }

    /** @return array<string, array<string, mixed>> */
    public function lastWritten(): array
    {
        return array_column($this->writtenEntries(), null, 'target');
    }

    public function callKey(TregEndpoint $endpoint, string $subject = ''): string
    {
        return hash('sha256', implode('|', [$this->id, $this->inputs_fingerprint, $this->attempt, $endpoint->value, $subject]));
    }

    /** @param Builder<self> $query */
    #[Scope]
    protected function forRecord(Builder $query, Model $record): void
    {
        $query->withoutGlobalScope(WorkspaceScope::class)
            ->where('workspace_id', $record->getAttribute('workspace_id'))
            ->where('record_type', $record->getMorphClass())
            ->where('record_id', $record->getKey());
    }

    /** @param Builder<self> $query */
    #[Scope]
    protected function lookups(Builder $query): void
    {
        $query->whereIn('kind', EnrichmentKind::lookups());
    }

    /** @param Builder<self> $query */
    #[Scope]
    protected function refreshDue(Builder $query): void
    {
        $query->lookups()->where('status', EnrichmentStatus::Applied)->where('looked_up_at', '<', now()->subMonths(self::REFRESH_MONTHS));
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'kind' => EnrichmentKind::class,
            'status' => EnrichmentStatus::class,
            'source' => CreationSource::class,
            'attempt' => 'integer',
            'profile' => 'encrypted:array',
            'written' => 'encrypted:array',
            'lookups' => 'integer',
            'cost_micro' => 'integer',
            'looked_up_at' => 'datetime',
            'reserved_month' => 'date',
        ];
    }
}
