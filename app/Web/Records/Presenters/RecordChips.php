<?php

declare(strict_types=1);

namespace App\Web\Records\Presenters;

use App\Enums\CrmEntity;
use App\Models\CustomAttribute;
use App\Web\Records\Enums\RecordPage;
use Filament\Models\Contracts\HasAvatar;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Relaticle\CustomAttributes\Models\CustomAttributeLink;
use Relaticle\CustomAttributes\Models\CustomAttributeRelationship;
use Relaticle\CustomAttributes\Services\Relationships\LinkReader;

/**
 * A linked record as every page draws it: its name and picture, the page it opens, and where the link came from.
 *
 * @phpstan-type Chip array{id: string, name: string, avatarUrl: ?string, avatarShape: string, icon: ?string, url: ?string, provenance: ?string}
 */
final readonly class RecordChips
{
    public function __construct(private LinkReader $linkReader) {}

    /**
     * @param  list<string>  $recordIds  the order the chips are drawn in
     * @param  array<string, string>  $provenance  record id => where its link came from
     * @return list<Chip>
     */
    public function build(CrmEntity $type, array $recordIds, array $provenance = []): array
    {
        return $recordIds === [] ? [] : $this->chips($type, $this->withPictures($type->model()::query()->whereKey($recordIds)->get())->all(), $recordIds, $provenance);
    }

    /**
     * Loads what the pictures read for every record at once, so a list of chips costs no query per record.
     *
     * @param  EloquentCollection<int, Model>  $records
     * @return EloquentCollection<int, Model>
     */
    public function withPictures(EloquentCollection $records): EloquentCollection
    {
        $probe = $records->withRelationshipAutoloading()->first();

        if (! $probe instanceof HasAvatar || ! $probe instanceof Model) {
            return $records;
        }

        // Only the picture knows the relations it reads, and media's forced loadMissing skips autoloading.
        $probe->getFilamentAvatarUrl();

        return $records->loadMissing(array_keys($probe->getRelations()));
    }

    /**
     * @param  array<int, Model>  $records
     * @param  array<int, int|string>  $recordIds  the order the chips are drawn in
     * @param  array<string, string>  $provenance  record id => where its link came from
     * @return list<Chip>
     */
    public function chips(CrmEntity $type, array $records, array $recordIds, array $provenance = []): array
    {
        return array_values(collect($records)
            ->sortBy(static fn (Model $record): int|false => array_search($record->getKey(), $recordIds, true))
            ->map(fn (Model $record): array => $this->chip($type, $record, $provenance[$record->getKey()] ?? null))
            ->all());
    }

    /**
     * Where each link came from. It says who made a link only when the caller loaded that member.
     *
     * @return array<string, string> record id => the sentence read on hover
     */
    public function provenance(Model $subject, CustomAttribute $attribute): array
    {
        // Provenance is read on a chip's hover, and only a paired relationship draws chips.
        if (! $attribute->supportsPairing() || ! $attribute->relationshipDefinition() instanceof CustomAttributeRelationship) {
            return [];
        }

        $provenance = [];

        foreach ($this->linkReader->orderedLinksFor($subject, $attribute) as $link) {
            $provenance[(string) $this->linkReader->otherEndId($link, $subject)] = $this->sentence($link);
        }

        return $provenance;
    }

    /**
     * @return Chip
     */
    private function chip(CrmEntity $type, Model $record, ?string $provenance): array
    {
        $page = RecordPage::from($type->relationName());
        $picture = $record instanceof HasAvatar ? $record->getFilamentAvatarUrl() : null;

        return [
            'id' => (string) $record->getKey(),
            'name' => (string) $record->getAttribute($type->titleColumn()),
            'avatarUrl' => $picture,
            'avatarShape' => $type === CrmEntity::Company ? 'rounded-md' : 'rounded-full',
            'icon' => $picture === null ? $type->iconPath() : null,
            'url' => $page->opensInForm() ? null : route("app.{$page->value}.view", ['record' => $record]),
            'provenance' => $provenance,
        ];
    }

    private function sentence(CustomAttributeLink $link): string
    {
        $actor = $link->relationLoaded('createdBy') ? $link->getRelation('createdBy')?->getAttribute('name') : null;

        return filled($actor)
            ? __('custom-attributes::custom-attributes.relationships.provenance.by_actor', ['actor' => $actor, 'time' => $link->active_from->diffForHumans()])
            : __('custom-attributes::custom-attributes.relationships.provenance.by_source', [
                'source' => __("custom-attributes::custom-attributes.relationships.sources.{$link->source->value}"),
                'time' => $link->active_from->diffForHumans(),
            ]);
    }
}
