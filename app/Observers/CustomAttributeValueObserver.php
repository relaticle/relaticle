<?php

declare(strict_types=1);

namespace App\Observers;

use App\Actions\CustomAttributes\EnsureTagOptionsExist;
use App\Events\CustomAttributeValuesChanged;
use App\Models\CustomAttributeValue;
use App\Support\ActivityLog\CustomAttributeChangeLog;
use App\Support\Media\UploadClaims;
use Illuminate\Database\Eloquent\Model;
use Relaticle\CustomAttributes\Models\CustomAttribute;

final readonly class CustomAttributeValueObserver
{
    public function __construct(
        private EnsureTagOptionsExist $ensureTagOptionsExist,
        private UploadClaims $uploadClaims,
        private CustomAttributeChangeLog $changeLog,
    ) {}

    public function saving(CustomAttributeValue $value): void
    {
        $this->uploadClaims->assertClaimable($value);
    }

    public function saved(CustomAttributeValue $value): void
    {
        if ($value->wasRecentlyCreated || $value->wasChanged(['string_value', 'text_value'])) {
            $this->uploadClaims->sync($value);
        }

        // Only multi-value fields (tags-input et al.) store an array in json_value;
        // scalar-typed fields leave it blank. Short-circuit before loading the
        // customAttribute relation so ordinary custom-attribute saves incur no extra query.
        if (blank($value->json_value)) {
            return;
        }

        $field = $value->customAttribute;

        // @phpstan-ignore identical.alwaysFalse (the customAttribute relation can resolve to null for an orphaned value row)
        if ($field === null) {
            return;
        }

        $this->ensureTagOptionsExist->execute($field, $value->json_value);
    }

    public function created(CustomAttributeValue $value): void
    {
        if ($this->readsLinks($value)) {
            return;
        }

        $this->changed($value, old: null);
    }

    public function updated(CustomAttributeValue $value): void
    {
        if ($this->readsLinks($value)) {
            return;
        }

        $column = CustomAttributeValue::getValueColumn($value->customAttribute->type);

        if (! $value->wasChanged($column)) {
            return;
        }

        $this->changed($value, $value->getOriginal($column));
    }

    // LogLinkChangeListener logs a link field for both records. A value row left on one is
    // pre-migration residue, and logging it would double the entry.
    private function readsLinks(CustomAttributeValue $value): bool
    {
        return $value->customAttribute->relationshipDefinition() !== null;
    }

    private function changed(CustomAttributeValue $value, mixed $old): void
    {
        event(new CustomAttributeValuesChanged([
            ['field' => $value->customAttribute, 'entity_id' => (string) $value->entity_id, 'old' => $old, 'new' => $value->getValue()],
        ]));
        $entity = $value->ownRecord();

        if (! $entity instanceof Model) {
            return;
        }

        $this->changeLog->record($entity, $value->customAttribute, $old, $value->getValue());
    }
}
