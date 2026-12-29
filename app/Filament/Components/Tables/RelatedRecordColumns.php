<?php

declare(strict_types=1);

namespace App\Filament\Components\Tables;

use App\Enums\CrmEntity;
use App\Enums\CustomAttributes\PeopleField;
use App\Enums\CustomAttributes\TaskField;
use App\Models\CustomAttribute;
use App\Models\CustomAttributeValue;
use App\Models\People;
use App\Models\Task;
use App\Support\CustomAttributes\PhoneValue;
use App\Support\CustomAttributes\WorkspaceCustomAttributes;
use Filament\Facades\Filament;
use Filament\Support\Facades\FilamentTimezone;
use Filament\Tables\Columns\Column;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Relaticle\CustomAttributes\Facades\CustomAttributes;

final class RelatedRecordColumns
{
    private const array SEARCHABLE_FIELDS = [PeopleField::JOB_TITLE, PeopleField::EMAILS];

    /**
     * @return array<int, Column>
     */
    public static function people(): array
    {
        return self::forPhone([
            RecordChipColumn::make('name')
                ->label(__('Name'))
                ->searchable(),
            ...self::customAttributes(People::class, [PeopleField::JOB_TITLE, PeopleField::EMAILS]),
        ]);
    }

    /**
     * @return array<int, Column>
     */
    public static function tasks(): array
    {
        $due = resolve(WorkspaceCustomAttributes::class)
            ->forEntity((string) Filament::getTenant()?->getKey(), CrmEntity::Task->value)
            ->firstWhere('code', TaskField::DUE_DATE->value);

        return self::forPhone([
            TextColumn::make('title')
                ->label(__('filament/resources/task.fields.title.label'))
                ->searchable(),
            ...self::customAttributes(Task::class, [TaskField::STATUS, TaskField::DUE_DATE]),
            RecordChipColumn::make('assignees.name')
                ->label(__('filament/resources/task.fields.assignees.label'))
                ->collapsed()
                ->searchable(),
        ], $due instanceof CustomAttribute ? [$due->getFieldName() => $due] : []);
    }

    /**
     * @return array<int, Column>
     */
    public static function notes(): array
    {
        return self::forPhone([
            TextColumn::make('title')
                ->label(__('filament/resources/note.fields.title.label'))
                ->searchable(),
            TextColumn::make('created_at')
                ->label(__('filament/resources/note.fields.created_at.label'))
                ->dateTime()
                ->sortable(),
        ], ['created_at' => null]);
    }

    /**
     * phone-lists.css lays a phone row out from these marks. The first column is the title.
     *
     * @template TColumn of Column
     *
     * @param  array<int, TColumn>  $columns
     * @param  array<string, ?CustomAttribute>  $dates
     * @return array<int, TColumn>
     */
    public static function forPhone(array $columns, array $dates = []): array
    {
        foreach (array_values($columns) as $position => $column) {
            $name = $column->getName();

            if ($position === 0) {
                $column->extraCellAttributes(['data-column-title' => '1'], merge: true);
            } elseif (array_key_exists($name, $dates)) {
                $column->extraCellAttributes(fn (Model $record): array => [
                    'data-column-trailing' => '1',
                    'data-phone-date' => PhoneValue::date($record, $name, $dates[$name], FilamentTimezone::get()),
                ], merge: true);
            }
        }

        return $columns;
    }

    /**
     * @param  class-string<Model>  $model
     * @param  array<int, PeopleField|TaskField>  $fields
     * @return array<int, Column>
     */
    private static function customAttributes(string $model, array $fields): array
    {
        $codes = array_map(fn (PeopleField|TaskField $field): string => $field->value, $fields);
        $builder = CustomAttributes::table()->forModel($model)->only($codes);
        $definitions = $builder->getFields()->keyBy('code');

        return $builder->columns()
            ->map(fn (Column $column): Column => self::withFixedSearch($column->toggleable(false), $definitions))
            ->all();
    }

    /**
     * @param  Collection<string, CustomAttribute>  $definitions
     */
    private static function withFixedSearch(Column $column, Collection $definitions): Column
    {
        $code = Str::after($column->getName(), 'custom_attributes.');
        $definition = $definitions->get($code);

        if (! $definition instanceof CustomAttribute) {
            return $column;
        }

        $searchableCodes = array_map(fn (PeopleField $field): string => $field->value, self::SEARCHABLE_FIELDS);

        return $column->searchable(
            in_array($code, $searchableCodes, true),
            fn (Builder $query, string $search): Builder => $query->whereHas('customAttributeValues', static function (Builder $values) use ($definition, $search): void {
                /** @var Builder<CustomAttributeValue> $values */
                $values->containingText($definition, $search);
            }),
        );
    }
}
