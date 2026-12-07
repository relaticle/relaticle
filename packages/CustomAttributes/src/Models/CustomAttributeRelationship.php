<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Models;

use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Carbon\CarbonInterface;
use InvalidArgumentException;
use Relaticle\CustomAttributes\CustomAttributes;
use Relaticle\CustomAttributes\Data\LinkEnd;
use Relaticle\CustomAttributes\Enums\LinkSide;
use Relaticle\CustomAttributes\Enums\RelationshipCardinality;
use Relaticle\CustomAttributes\Models\Scopes\TenantScope;
use Relaticle\CustomAttributes\Observers\CustomAttributeRelationshipObserver;

/**
 * @property int $id
 * @property string $code
 * @property string $from_entity_type
 * @property string $to_entity_type
 * @property RelationshipCardinality $cardinality
 * @property ?int $from_field_id
 * @property ?int $to_field_id
 * @property bool $is_symmetric
 * @property CarbonInterface $created_at
 * @property CarbonInterface $updated_at
 */
#[ScopedBy([TenantScope::class])]
#[ObservedBy(CustomAttributeRelationshipObserver::class)]
#[\Illuminate\Database\Eloquent\Attributes\Unguarded]
class CustomAttributeRelationship extends Model
{
    /**
     * @param  array<string, mixed>  $attributes
     */
    public function __construct(array $attributes = [])
    {
        if ($this->table === null) {
            $this->setTable(
                config('custom-attributes.database.table_names.custom_attribute_relationships')
            );
        }

        parent::__construct($attributes);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'cardinality' => RelationshipCardinality::class,
            'is_symmetric' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<CustomAttribute, $this>
     */
    public function fromField(): BelongsTo
    {
        return $this->belongsTo(CustomAttributes::customAttributeModel(), 'from_field_id');
    }

    /**
     * @return BelongsTo<CustomAttribute, $this>
     */
    public function toField(): BelongsTo
    {
        return $this->belongsTo(CustomAttributes::customAttributeModel(), 'to_field_id');
    }

    public function end(LinkSide $side): LinkEnd
    {
        return match ($side) {
            LinkSide::From => new LinkEnd($side, $this->from_entity_type, $this->from_field_id),
            LinkSide::To => new LinkEnd($side, $this->to_entity_type, $this->to_field_id),
        };
    }

    /**
     * The end the given slot sits on.
     */
    public function nearEnd(CustomAttribute $field): LinkEnd
    {
        $key = $field->getKey();

        // An empty slot is null on both sides, so a keyless field would match the from slot
        // of every one-way definition.
        if ($key !== null) {
            if ($key === $this->from_field_id) {
                return $this->end(LinkSide::From);
            }

            if ($key === $this->to_field_id) {
                return $this->end(LinkSide::To);
            }
        }

        throw new InvalidArgumentException(sprintf('Field [%s] does not belong to relationship [%s].', $key ?? 'unsaved', $this->code));
    }

    /**
     * The end the given slot points at.
     */
    public function farEnd(CustomAttribute $field): LinkEnd
    {
        return $this->end($this->nearEnd($field)->side->opposite());
    }

    /**
     * Writes always name one end: a symmetric edge is stored from the canonical side, so
     * both of its slots write as the from end.
     */
    public function writeEnd(CustomAttribute $field): LinkEnd
    {
        return $this->is_symmetric
            ? $this->end(LinkSide::From)
            : $this->nearEnd($field);
    }

    /**
     * A symmetric definition renders one field that reads both ends of its edges.
     *
     * @return list<LinkEnd>
     */
    public function readEnds(CustomAttribute $field): array
    {
        return $this->is_symmetric
            ? [$this->end(LinkSide::From), $this->end(LinkSide::To)]
            : [$this->nearEnd($field)];
    }

    /**
     * A cardinality in the given slot's own terms: a to-end field reads the definition
     * backwards, so what is stored as many_to_one holds many records there. The transform is
     * its own inverse, so the same call converts that field's answer back for storage.
     */
    public function orientCardinality(CustomAttribute $field, RelationshipCardinality $cardinality): RelationshipCardinality
    {
        return $this->nearEnd($field)->side === LinkSide::To
            ? $cardinality->inverse()
            : $cardinality;
    }

    public function isHeadless(): bool
    {
        return $this->from_field_id === null && $this->to_field_id === null;
    }
}
