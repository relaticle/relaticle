<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Support;

use Filament\Models\Contracts\HasName;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use Relaticle\CustomAttributes\Data\AvatarConfiguration;
use Relaticle\CustomAttributes\Data\EntityConfigurationData;
use Relaticle\CustomAttributes\Enums\WriteSource;
use Relaticle\CustomAttributes\Models\CustomAttribute;
use Relaticle\CustomAttributes\Models\CustomAttributeLink;
use Relaticle\CustomAttributes\Models\CustomAttributeRelationship;
use Relaticle\CustomAttributes\Services\Relationships\LinkReader;

/**
 * One linked record as the chip every record-side surface draws: a name, an avatar, a page to
 * open, and where the link came from. Built once so the table, the infolist and the picker
 * cannot describe the same link differently.
 *
 * @internal
 */
final readonly class RecordChips
{
    public function __construct(private LinkReader $linkReader) {}

    /**
     * @param  array<int, int|string>  $recordIds  the order the chips are drawn in
     * @param  array<string, string>  $provenance  chip id => the sentence read on hover
     * @return array<int, array{id: string, name: string, avatarUrl: ?string, avatarShape: string, icon: ?string, url: ?string, provenance: ?string}>
     */
    public function build(?EntityConfigurationData $entity, array $recordIds, array $provenance = []): array
    {
        if (! $entity instanceof EntityConfigurationData || $recordIds === []) {
            return [];
        }

        $records = $this->withAvatarRelations($entity, $entity->newQuery()->whereKey($recordIds)->get());

        return $this->chips($entity, $records->all(), $recordIds, $provenance);
    }

    /**
     * Loads the relations the avatar reads for every record at once, so a list of chips or
     * options costs no query per record.
     *
     * @param  EloquentCollection<int, Model>  $records
     * @return EloquentCollection<int, Model>
     */
    public function withAvatarRelations(EntityConfigurationData $entity, EloquentCollection $records): EloquentCollection
    {
        $probe = $records->withRelationshipAutoloading()->first();
        $avatar = $entity->getAvatarConfiguration();

        if (! $probe instanceof Model || ! $avatar instanceof AvatarConfiguration || ! $avatar->hasAttribute()) {
            return $records;
        }

        // Only the avatar accessor knows the relations it reads, and media's forced loadMissing skips autoloading.
        $probe->getAttribute($avatar->attribute);

        return $records->loadMissing(array_keys($probe->getRelations()));
    }

    /**
     * @param  array<int, Model>  $records  already loaded, such as every linked record on a table page
     * @param  array<int, int|string>  $recordIds  the order the chips are drawn in
     * @param  array<string, string>  $provenance  chip id => the sentence read on hover
     * @return array<int, array{id: string, name: string, avatarUrl: ?string, avatarShape: string, icon: ?string, url: ?string, provenance: ?string}>
     */
    public function chips(EntityConfigurationData $entity, array $records, array $recordIds, array $provenance = []): array
    {
        $avatarConfiguration = $entity->getAvatarConfiguration();
        $titleAttribute = $entity->getPrimaryAttribute();

        return collect($records)
            ->sortBy(fn (Model $record): int|false => array_search($record->getKey(), $recordIds, true))
            ->map(function (Model $record) use ($entity, $avatarConfiguration, $titleAttribute, $provenance): array {
                $id = (string) $record->getKey();
                $name = $record->getAttribute($titleAttribute);
                $avatarUrl = $this->avatarUrl($record, $avatarConfiguration);

                return [
                    'id' => $id,
                    'name' => is_scalar($name) ? (string) $name : '',
                    'avatarUrl' => $avatarUrl,
                    'avatarShape' => $avatarConfiguration?->getCssClass() ?? 'rounded-full',
                    'icon' => blank($avatarUrl) && $avatarConfiguration?->hasAttribute() ? $entity->getIcon() : null,
                    'url' => $this->recordUrl($record, $entity),
                    'provenance' => $provenance[$id] ?? null,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * Where each link came from, keyed by the record on the far end. Read from rows the caller
     * already holds: an actor name needs the morph loaded, and a table page that has not
     * loaded it says when the link was made rather than paying a query per row for who.
     *
     * @return array<string, string>
     */
    public function provenance(Model $subject, CustomAttribute $customAttribute): array
    {
        $definition = $customAttribute->relationshipDefinition();

        // Provenance is read on a chip's hover, and only a paired relationship draws chips.
        if (! $customAttribute->supportsPairing() || ! $definition instanceof CustomAttributeRelationship) {
            return [];
        }

        $provenance = [];

        foreach ($this->linkReader->orderedLinksFor($subject, $customAttribute) as $link) {
            $id = (string) $this->linkReader->otherEndId($link, $subject);
            $provenance[$id] = $this->sentence($link);
        }

        return $provenance;
    }

    /**
     * The page a resource opens the record on, or null when the host registered no resource.
     * A named page the resource does not define is a configuration mistake, not a missing
     * link, so it is reported rather than swallowed.
     */
    public function recordUrl(Model $record, EntityConfigurationData $entity): ?string
    {
        $recordPage = $entity->getRecordPage();
        $resourceClass = $entity->getResourceClass();

        if ($recordPage === null || $resourceClass === null || ! class_exists($resourceClass)) {
            return null;
        }

        if (! method_exists($resourceClass, 'getUrl') || ! method_exists($resourceClass, 'getPages')) {
            return null;
        }

        if (! array_key_exists($recordPage, $resourceClass::getPages())) {
            throw new InvalidArgumentException(sprintf(
                "Entity '%s' has recordPage '%s' but %s does not define a '%s' page. Available pages: %s.",
                $entity->getLabelSingular(),
                $recordPage,
                class_basename($resourceClass),
                $recordPage,
                implode(', ', array_keys($resourceClass::getPages())),
            ));
        }

        return $resourceClass::getUrl($recordPage, ['record' => $record]);
    }

    /**
     * The page that creates a record of the target entity, for the picker's create-new. A host
     * whose resource has no create page gets no create-new rather than a dead link.
     */
    public function createUrl(EntityConfigurationData $entity): ?string
    {
        $resourceClass = $entity->getResourceClass();

        if ($resourceClass === null || ! class_exists($resourceClass)) {
            return null;
        }

        if (! method_exists($resourceClass, 'getUrl') || ! method_exists($resourceClass, 'getPages')) {
            return null;
        }

        return array_key_exists('create', $resourceClass::getPages())
            ? $resourceClass::getUrl('create')
            : null;
    }

    private function sentence(CustomAttributeLink $link): string
    {
        $when = $link->active_from->diffForHumans();

        $actor = $this->actorName($link);

        if ($actor !== null) {
            return __('custom-attributes::custom-attributes.relationships.provenance.by_actor', [
                'actor' => $actor,
                'time' => $when,
            ]);
        }

        return __('custom-attributes::custom-attributes.relationships.provenance.by_source', [
            'source' => $this->sourceLabel($link->source),
            'time' => $when,
        ]);
    }

    private function sourceLabel(WriteSource $source): string
    {
        return __('custom-attributes::custom-attributes.relationships.sources.'.$source->value);
    }

    private function actorName(CustomAttributeLink $link): ?string
    {
        if (! $link->relationLoaded('createdBy')) {
            return null;
        }

        $actor = $link->getRelation('createdBy');

        if (! $actor instanceof Model) {
            return null;
        }

        if ($actor instanceof HasName) {
            $name = $actor->getFilamentName();

            return $name instanceof Htmlable
                ? html_entity_decode(strip_tags($name->toHtml()), ENT_QUOTES | ENT_HTML5, 'UTF-8')
                : $name;
        }

        $name = $actor->getAttribute('name');

        return is_scalar($name) && (string) $name !== '' ? (string) $name : null;
    }

    private function avatarUrl(Model $record, ?AvatarConfiguration $avatarConfiguration): ?string
    {
        if (! $avatarConfiguration instanceof AvatarConfiguration || ! $avatarConfiguration->hasAttribute()) {
            return null;
        }

        $url = $record->getAttribute($avatarConfiguration->attribute);

        return is_scalar($url) && (string) $url !== '' ? (string) $url : null;
    }
}
