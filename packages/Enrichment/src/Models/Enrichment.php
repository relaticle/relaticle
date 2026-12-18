<?php

declare(strict_types=1);

namespace Relaticle\Enrichment\Models;

use App\Enums\CreationSource;
use App\Enums\MediaCollection;
use App\Models\Company;
use App\Models\Concerns\HasWorkspace;
use App\Models\CustomAttribute;
use App\Models\People;
use App\Models\Scopes\WorkspaceScope;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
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
use Relaticle\Enrichment\Actions\WriteEnrichedValues;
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
 * @property list<array<string, mixed>>|null $candidates
 * @property array<string, mixed>|null $profile
 * @property list<array<string, mixed>>|null $written
 * @property list<string>|null $dismissed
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
    'inputs_fingerprint', 'attempt', 'candidates', 'profile', 'written', 'dismissed', 'error', 'lookups', 'cost_micro',
    'looked_up_at', 'reserved_month',
])]
final class Enrichment extends Model
{
    public const int LOST_PHOTO_SECONDS = 3600;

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

    /** @param array<string, mixed> $entry */
    public static function holds(People|Company $record, array $entry): bool
    {
        $target = $entry['target'];
        if (isset(self::IMAGES[$target])) {
            return $entry['after'] !== null && $record->getFirstMedia(self::IMAGES[$target]->value)?->uuid === $entry['after'];
        }

        $column = WriteEnrichedValues::COLUMNS[$target] ?? null;
        if ($column !== null) {
            return $record->getAttribute($column) === $entry['after'];
        }

        $attribute = $record->customAttributeValues->pluck('customAttribute')
            ->first(static fn (mixed $attribute): bool => $attribute instanceof CustomAttribute && $attribute->code === $target);
        $current = $attribute instanceof CustomAttribute ? $record->getCustomAttributeValue($attribute) : null;
        $current = $current instanceof CarbonInterface ? $current->toDateString() : $current;

        return $current === $entry['after'] || (is_array($current) && array_values($current) === [$entry['after']]);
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
    protected function removable(Builder $query): void
    {
        $query->where(static fn (Builder $held): Builder => $held->whereNotNull('written')->orWhereNotNull('profile')->orWhereNotNull('candidates'));
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'kind' => EnrichmentKind::class,
            'status' => EnrichmentStatus::class,
            'source' => CreationSource::class,
            'attempt' => 'integer',
            'candidates' => 'encrypted:array',
            'profile' => 'encrypted:array',
            'written' => 'encrypted:array',
            'dismissed' => 'array',
            'lookups' => 'integer',
            'cost_micro' => 'integer',
            'looked_up_at' => 'datetime',
            'reserved_month' => 'date',
        ];
    }
}
