<?php

declare(strict_types=1);

namespace App\Models;

use App\Data\StageOptionSettings;
use App\Models\ActivityLog\Activity;
use App\Support\ActivityLog\ActivityValue;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Relaticle\CustomAttributes\Data\CustomAttributeOptionSettingsData;
use Relaticle\CustomAttributes\Models\CustomAttributeOption as BaseCustomAttributeOption;
use Relaticle\CustomAttributes\Models\Scopes\ActivableScope;
use Relaticle\CustomAttributes\Models\Scopes\SortOrderScope;
use Relaticle\CustomAttributes\Models\Scopes\TenantScope;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * @property CustomAttributeOptionSettingsData $settings
 */
#[ScopedBy([TenantScope::class, SortOrderScope::class])]
final class CustomAttributeOption extends BaseCustomAttributeOption
{
    use HasUlids;
    use LogsActivity;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['settings' => StageOptionSettings::class.':default'];
    }

    protected static function booted(): void
    {
        // The package's repeater and its settings class carry no celebrate flag, so a save through either would drop the stored one.
        self::saving(function (self $option): void {
            if (! $option->isDirty('settings')) {
                return;
            }

            $settings = $option->settings;
            $kept = $option->getOriginal('settings');
            $celebrate = $option->celebrates() ?? ($kept instanceof StageOptionSettings ? $kept->celebrate : null);

            if (! $settings instanceof StageOptionSettings || $settings->celebrate !== $celebrate) {
                $option->settings = StageOptionSettings::from([...$settings->toArray(), 'celebrate' => $celebrate]);
            }
        });
    }

    public function celebrates(): ?bool
    {
        return $this->settings instanceof StageOptionSettings ? $this->settings->celebrate : null;
    }

    public function customAttribute(): BelongsTo
    {
        return parent::customAttribute()->withoutGlobalScope(ActivableScope::class);
    }

    public function beforeActivityLogged(Activity $activity, string $eventName): void
    {
        if (! $this->loadMissing('customAttribute')->customAttribute?->settings?->encrypted) {
            return;
        }

        $changes = $activity->attribute_changes?->toArray() ?? [];

        foreach (['attributes', 'old'] as $side) {
            if (filled($changes[$side]['name'] ?? null)) {
                $changes[$side]['name'] = ActivityValue::REDACTED;
            }
        }

        $activity->attribute_changes = collect($changes);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['name', 'settings'])
            ->useAttributeRawValues(['name'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges()
            ->useLogName('crm')
            ->setDescriptionForEvent(fn (string $eventName): string => $eventName);
    }
}
