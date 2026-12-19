<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Relaticle\CustomAttributes\Models\Contracts\HasCustomAttributes;
use Relaticle\CustomAttributes\Models\CustomAttribute;

final readonly class ValueMenuTarget
{
    /** @return array<string, string|true> */
    public static function attributes(mixed $record, CustomAttribute $attribute): array
    {
        if (! $record instanceof Model || ! $record instanceof HasCustomAttributes || ! $record->exists || $attribute->requiresRelationship()) {
            return [];
        }

        return [
            'data-value-menu' => (string) $attribute->getKey(),
            'data-value-menu-record' => self::key($record),
            ...($attribute->settings->read_only || Gate::denies('update', $record) ? ['data-value-menu-locked' => true] : []),
        ];
    }

    public static function key(Model $record): string
    {
        return $record->getMorphClass().':'.$record->getKey();
    }
}
