<?php

declare(strict_types=1);

namespace App\Filament\Resources\TaskResource\Forms;

use App\Enums\CustomAttributes\TaskField;
use App\Filament\Components\Forms\LinkedRecordsSelect;
use App\Filament\Components\Forms\WorkspaceMemberSelect;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Schema;
use Relaticle\CustomAttributes\Facades\CustomAttributes;

final class TaskForm
{
    /**
     * @param  array<string>  $excludeFields
     *
     * @throws \Exception
     */
    public static function get(Schema $schema, array $excludeFields = []): Schema
    {
        $propertyCodes = [TaskField::STATUS->value, TaskField::PRIORITY->value, TaskField::DUE_DATE->value];
        $placedCodes = [...$propertyCodes, TaskField::DESCRIPTION->value];

        return $schema
            ->components([
                TextInput::make('title')
                    ->label(__('filament/resources/task.fields.title.label'))
                    ->required()
                    ->maxLength(255),
                self::customAttributeRow(array_values(array_diff($propertyCodes, $excludeFields))),
                Grid::make(['default' => 1, 'sm' => 3])
                    ->schema([
                        WorkspaceMemberSelect::make('assignees')
                            ->label(__('filament/resources/task.fields.assignees.label'))
                            ->placeholder(__('filament/resources/task.fields.assignees.placeholder'))
                            ->multiple()
                            ->relationship('assignees', 'name')
                            ->nullable(),
                        LinkedRecordsSelect::make('relations')
                            ->withoutRelations($excludeFields)
                            ->columnSpan(['default' => 1, 'sm' => 2]),
                    ]),
                CustomAttributes::form()->only([TaskField::DESCRIPTION->value])->except($excludeFields)->build(),
                CustomAttributes::form()->except([...$placedCodes, ...$excludeFields])->build(),
            ])
            ->columns(1);
    }

    /**
     * @param  array<int, string>  $codes
     */
    private static function customAttributeRow(array $codes): Grid
    {
        return Grid::make(['default' => 1, 'sm' => max(count($codes), 1)])
            ->schema(array_map(
                fn (string $code): Grid => CustomAttributes::form()->only([$code])->build(),
                $codes,
            ));
    }
}
