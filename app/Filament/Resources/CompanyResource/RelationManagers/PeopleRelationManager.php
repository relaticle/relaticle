<?php

declare(strict_types=1);

namespace App\Filament\Resources\CompanyResource\RelationManagers;

use App\Filament\Components\Tables\RelatedRecordColumns;
use App\Filament\Concerns\CountsRelatedRecords;
use App\Filament\Concerns\LabelsRelationFromResource;
use App\Filament\Resources\PeopleResource;
use App\Models\People;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Size;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Relaticle\CustomAttributes\Facades\CustomAttributes;

final class PeopleRelationManager extends RelationManager
{
    use CountsRelatedRecords;
    use LabelsRelationFromResource;

    protected static string $relationship = 'people';

    protected static string|\BackedEnum|null $icon = 'lucide-user';

    protected static function labelResource(): string
    {
        return PeopleResource::class;
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->required()
                    ->maxLength(255)
                    ->columnSpanFull(),
                CustomAttributes::form()->build()
                    ->columnSpanFull()
                    ->columns(),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('name')
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('media'))
            ->columns(RelatedRecordColumns::people())
            ->headerActions([
                CreateAction::make()->icon('lucide-plus')->size(Size::Small),
            ])
            ->recordActions([
                ActionGroup::make([
                    ViewAction::make()
                        ->url(fn (People $record): string => PeopleResource::getUrl('view', ['record' => $record])),
                    EditAction::make(),
                    DeleteAction::make(),
                ]),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
