<?php

declare(strict_types=1);

namespace App\Data;

use App\Enums\CrmEntity;
use App\Enums\MediaCollection;
use App\Models\Company;
use App\Models\People;
use App\Models\User;
use Closure;
use Filament\Models\Contracts\HasAvatar;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\MediaLibrary\HasMedia;

final readonly class LinkOption
{
    public function __construct(
        public string $id,
        public string $label,
        public ?string $image = null,
        public ?string $icon = null,
        public bool $circular = true,
    ) {}

    /** @return list<string> */
    public static function columns(Model $model, string $titleColumn): array
    {
        $columns = [$model->getKeyName(), $titleColumn];

        if (in_array(SoftDeletes::class, class_uses_recursive($model), true)) {
            $columns[] = 'deleted_at';
        }

        if ($model instanceof User) {
            $columns[] = 'profile_photo_path';
        }

        if ($model instanceof Company) {
            $columns[] = 'workspace_id';
        }

        return array_map($model->qualifyColumn(...), array_values(array_unique($columns)));
    }

    /** @return array<int|string, Closure(Relation<*, *, *>): mixed|string> */
    public static function marks(Model $model): array
    {
        $collection = match (true) {
            $model instanceof People => MediaCollection::Avatar->value,
            defined($model::class.'::LOGO_MEDIA_COLLECTION') => constant($model::class.'::LOGO_MEDIA_COLLECTION'),
            default => null,
        };

        if (! $model instanceof HasAvatar || ! $model instanceof HasMedia || $collection === null) {
            return [];
        }

        return [
            'media' => fn (Relation $media): Relation => $media->where('collection_name', $collection),
            ...($model instanceof Company ? ['domainValue'] : []),
        ];
    }

    public static function forRecord(Model $record, string $label, ?CrmEntity $entity = null): self
    {
        $image = $record instanceof HasAvatar ? $record->getFilamentAvatarUrl() : null;

        return new self(
            id: (string) $record->getKey(),
            label: $label,
            image: $image,
            icon: $entity?->iconPath(),
            circular: $entity !== CrmEntity::Company,
        );
    }

    /**
     * @return array{id: string, label: string, image: ?string, icon: ?string, circular: bool}
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'label' => $this->label,
            'image' => $this->image,
            'icon' => $this->icon,
            'circular' => $this->circular,
        ];
    }
}
