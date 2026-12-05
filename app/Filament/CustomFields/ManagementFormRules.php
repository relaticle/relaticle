<?php

declare(strict_types=1);

namespace App\Filament\CustomFields;

use App\Models\CustomField;
use App\Support\CustomFieldOptionPlan;
use Filament\Actions\Action;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Relaticle\CustomFields\Livewire\ManageFieldsTable;

/**
 * The package's settings page writes definitions through its own form, which knows none of
 * the app's rules. Its actions run these checks before they write anything.
 */
final class ManagementFormRules
{
    public static function register(): void
    {
        Action::configureUsing(fn (Action $action): Action => $action->getName() === 'editField'
            ? $action->before(function (Component $livewire, ?CustomField $record): void {
                self::check($livewire, $record);
            })
            : $action);
    }

    /**
     * @throws ValidationException
     */
    private static function check(Component $livewire, ?CustomField $record): void
    {
        $schema = $livewire instanceof ManageFieldsTable ? $livewire->{$livewire->getMountedActionSchemaName()} : null;

        if (! $schema instanceof Schema || ! $record instanceof CustomField) {
            return;
        }

        try {
            CustomFieldOptionPlan::assertKeepsDone($record, self::optionNamesById(data_get($schema->getRawState(), 'options')));
        } catch (ValidationException $exception) {
            throw ValidationException::withMessages(collect($exception->errors())
                ->mapWithKeys(fn (array $messages, string $key): array => ["{$schema->getStatePath()}.{$key}" => $messages])
                ->all());
        }
    }

    /**
     * @return array<string, string>
     */
    private static function optionNamesById(mixed $options): array
    {
        return collect(is_array($options) ? $options : [])
            ->filter(fn (mixed $option, int|string $key): bool => is_array($option) && str_starts_with((string) $key, 'record-'))
            ->mapWithKeys(fn (array $option, int|string $key): array => [Str::after((string) $key, 'record-') => trim((string) ($option['name'] ?? ''))])
            ->all();
    }
}
