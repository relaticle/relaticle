<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\LazyCollection;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Throwable;

#[Description('Remove media and its files when the record that owned it no longer exists')]
#[Signature('media:purge-orphaned {--force : Remove the media instead of reporting it}')]
final class PurgeOrphanedMediaCommand extends Command
{
    public function handle(): int
    {
        $purged = 0;

        foreach ($this->orphans() as $media) {
            $this->info("Media {$media->getKey()} [{$media->collection_name}] on missing {$media->model_type} {$media->model_id}");

            if ($this->option('force')) {
                try {
                    $media->delete();
                } catch (Throwable $exception) {
                    $this->warn("Media {$media->getKey()}: {$exception->getMessage()}, skipped.");

                    continue;
                }
            }

            $purged++;
        }

        $this->comment($this->option('force')
            ? "{$purged} orphaned media item(s) removed."
            : "{$purged} orphaned media item(s) would be removed. Re-run with --force to remove them.");

        return self::SUCCESS;
    }

    // Owners are read from their table, not their model, so soft-deleted and other-workspace records still count as present.
    /** @return LazyCollection<int, Media> */
    private function orphans(): LazyCollection
    {
        $owners = Media::query()->distinct()->pluck('model_type')
            ->mapWithKeys(fn (string $type): array => [$type => Relation::getMorphedModel($type) ?? $type])
            ->filter(fn (string $class): bool => is_subclass_of($class, Model::class))
            ->map(fn (string $class): Model => new $class);

        if ($owners->isEmpty()) {
            return LazyCollection::empty();
        }

        return Media::query()
            ->where(function (Builder $query) use ($owners): void {
                foreach ($owners as $type => $owner) {
                    $query->orWhere(fn (Builder $query): Builder => $query
                        ->where('model_type', $type)
                        ->whereNotExists(fn (QueryBuilder $exists): QueryBuilder => $exists
                            ->selectRaw('1')
                            ->from($owner->getTable())
                            ->whereColumn($owner->getQualifiedKeyName(), 'media.model_id')));
                }
            })
            ->lazyById();
    }
}
