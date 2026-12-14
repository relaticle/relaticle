<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Enrichment;

use App\Enums\CustomAttributes\PeopleField;
use App\Models\People;
use Filament\Actions\Contracts\HasActions;
use Filament\Actions\EditAction;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\ValidationException;

final class ProtectLinkedInEdits
{
    public static function register(): void
    {
        EditAction::configureUsing(static function (EditAction $action): void {
            $workspace = config('hq.workspace_id');

            if (! LinkedInPilot::enabled() || Filament::getTenant()?->getKey() !== $workspace) {
                return;
            }

            $action
                ->afterFormFilled(static function (EditAction $action, HasActions $livewire, mixed $record) use ($workspace): void {
                    $links = $action->getRawData()['custom_attributes']['linkedin'] ?? null;
                    if ($record instanceof People && $record->workspace_id === $workspace && is_array($links)) {
                        $livewire->mergeMountedActionArguments(['linkedinOriginal' => self::fingerprint($record, $links)]);
                    }
                })
                ->mutateDataUsing(self::resolveConflict(...));
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function resolveConflict(EditAction $action, mixed $record, array $data): array
    {
        $draft = $data['custom_attributes']['linkedin'] ?? null;
        if (! $record instanceof People || $record->workspace_id !== config('hq.workspace_id') || ! is_array($draft)) {
            return $data;
        }

        // The panel's edit transaction holds the person lock even when there is no value row yet.
        $person = People::query()->whereKey($record->getKey())->lockForUpdate()->firstOrFail();
        $field = $person->customAttributes()->active()
            ->where('code', PeopleField::LINKEDIN->value)
            ->where('type', PeopleField::LINKEDIN->getFieldType())
            ->first();

        if (! $field) {
            return $data;
        }

        $values = $person->customAttributeValues()
            ->where('custom_attribute_id', $field->getKey())
            ->with('customAttribute')
            ->lockForUpdate()
            ->get();
        $person->setRelation('customAttributeValues', $values);
        $current = $person->getCustomAttributeValue($field) ?? [];
        $original = $action->getArguments()['linkedinOriginal'] ?? null;

        if ($original === self::fingerprint($person, $draft)) {
            $data['custom_attributes']['linkedin'] = $current;
        } elseif ($draft !== $current && $original !== self::fingerprint($person, $current)) {
            throw ValidationException::withMessages([
                "mountedActions.{$action->getNestingIndex()}.data.custom_attributes.linkedin" => __('cloud::enrichment.edit_conflict'),
            ]);
        }

        return $data;
    }

    /** @param array<array-key, mixed> $links */
    private static function fingerprint(People $person, array $links): string
    {
        $key = hash_hkdf('sha256', Crypt::getKey(), 32, 'relaticle.linkedin.edit.v1');

        return hash_hmac('sha256', json_encode([$person->getKey(), array_values($links)], JSON_THROW_ON_ERROR), $key);
    }
}
