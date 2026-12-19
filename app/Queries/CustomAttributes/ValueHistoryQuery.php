<?php

declare(strict_types=1);

namespace App\Queries\CustomAttributes;

use App\Models\ActivityLog\Activity;
use App\Models\ActivityLog\Scopes\WorkspaceScope;
use App\Models\CustomAttribute;
use App\Models\User;
use App\Support\ActivityLog\ActivityValue;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Relaticle\CustomAttributes\Data\ValueChange;
use Relaticle\CustomAttributes\Enums\WriteSource;

final readonly class ValueHistoryQuery
{
    private const int LIMIT = 50;

    /** @return list<ValueChange> */
    public function changes(User $user, Model $record, CustomAttribute $attribute): array
    {
        $workspaceId = (string) $record->getAttribute('workspace_id');

        if ($user->cannot('view', $record)
            || $attribute->tenant_id !== $workspaceId
            || $attribute->entity_type !== $record->getMorphClass()) {
            return [];
        }

        $changes = [];

        $entries = Activity::query()
            ->withoutGlobalScope(WorkspaceScope::class)
            ->where('workspace_id', $workspaceId)
            ->forSubject($record)
            ->changingAttribute($attribute->code)
            ->with('causer')
            ->latest('id')
            ->limit(self::LIMIT)
            ->get();

        foreach ($entries as $entry) {
            $change = $entry->attributeChange($attribute->code);

            if ($change !== null) {
                $changes[] = $this->change($entry, $change['new'] ?? null);
            }
        }

        return $changes;
    }

    private function change(Activity $entry, mixed $new): ValueChange
    {
        $source = $entry->source?->writeSource() ?? WriteSource::User;
        $member = $entry->source?->namesActor() === true ? null : $entry->causer;
        $value = ActivityValue::display($new);

        return new ValueChange(
            source: $source,
            actor: $entry->causerLabel(),
            avatarUrl: $member instanceof User ? $member->profile_photo_url : null,
            at: CarbonImmutable::instance($entry->created_at),
            value: $value === ActivityValue::EMPTY ? null : $value,
        );
    }
}
