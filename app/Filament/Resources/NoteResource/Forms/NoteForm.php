<?php

declare(strict_types=1);

namespace App\Filament\Resources\NoteResource\Forms;

use App\Enums\CustomAttributes\NoteField;
use App\Filament\Components\Forms\LinkedRecordsSelect;
use App\Models\Note;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Relaticle\CustomAttributes\Facades\CustomAttributes;

final class NoteForm
{
    /**
     * @param  array<string>  $excludeFields
     *
     * @throws \Exception
     */
    public static function get(Schema $schema, array $excludeFields = []): Schema
    {
        return $schema
            ->components([
                TextInput::make('title')
                    ->label(__('filament/resources/note.fields.title.label'))
                    ->rules(['max:'.Note::TITLE_MAX_LENGTH])
                    ->required(),
                LinkedRecordsSelect::make('relations')->withoutRelations($excludeFields),
                CustomAttributes::form()->only([NoteField::BODY->value])->build(),
                CustomAttributes::form()->except([NoteField::BODY->value])->build(),
            ])
            ->columns(1);
    }
}
