<?php

declare(strict_types=1);

namespace App\Queries\CustomAttributes;

use App\Enums\CreationSource;
use App\Models\ActivityLog\Activity;
use App\Models\CustomAttribute;
use App\Models\User;
use App\Support\ActivityLog\ActivityValue;
use App\Support\ActivityLog\LabelledChangeLog;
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
        if ($user->cannot('view', $record)) {
            return [];
        }

        $changes = [];

        $entries = Activity::query()
            ->where('subject_type', $record->getMorphClass())
            ->where('subject_id', $record->getKey())
            ->where('event', LabelledChangeLog::EVENT)
            ->whereJsonContains('properties->'.LabelledChangeLog::EVENT, [['code' => $attribute->code]])
            ->with('causer')
            ->latest('id')
            ->limit(self::LIMIT)
            ->get();

        foreach ($entries as $entry) {
            $change = $this->changeOf($entry, $attribute->code);

            if ($change !== null) {
                $changes[] = $this->change($entry, $change['new'] ?? null);
            }
        }

        return $changes;
    }

    /** @return array<array-key, mixed>|null */
    private function changeOf(Activity $entry, string $code): ?array
    {
        $changes = $entry->properties->get(LabelledChangeLog::EVENT);

        foreach (is_array($changes) ? $changes : [] as $change) {
            if (is_array($change) && ($change['code'] ?? null) === $code) {
                return $change;
            }
        }

        return null;
    }

    private function change(Activity $entry, mixed $new): ValueChange
    {
        $source = match ($entry->source) {
            CreationSource::ENRICHMENT => WriteSource::Enrichment,
            CreationSource::AI => WriteSource::Ai,
            default => WriteSource::User,
        };
        $member = $source === WriteSource::User ? $entry->causer : null;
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
