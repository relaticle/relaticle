<?php

declare(strict_types=1);

namespace App\Filament\Resources\OpportunityResource\RelationManagers;

use App\Filament\Actions\CreateTaskAction;
use App\Filament\Actions\EditTaskAction;
use App\Filament\Actions\LinkedRecordActions;
use App\Filament\Components\Tables\RelatedRecordColumns;
use App\Filament\Concerns\CountsRelatedRecords;
use App\Filament\Concerns\LabelsRelationFromResource;
use App\Filament\Concerns\TicksTasks;
use App\Filament\Resources\TaskResource;
use App\Filament\Resources\TaskResource\Forms\TaskForm;
use App\Filament\Tables\RowActions;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Size;
use Filament\Tables\Table;

final class TasksRelationManager extends RelationManager
{
    use CountsRelatedRecords;
    use LabelsRelationFromResource;
    use TicksTasks;

    protected static string $relationship = 'tasks';

    protected static string|\BackedEnum|null $icon = 'lucide-clipboard-check';

    protected static function labelResource(): string
    {
        return TaskResource::class;
    }

    public function form(Schema $schema): Schema
    {
        return TaskForm::get($schema, ['opportunities']);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('title')
            ->columns(RelatedRecordColumns::tasks())
            ->headerActions([
                CreateTaskAction::make()->icon('lucide-plus')->size(Size::Small),
                LinkedRecordActions::attach(),
            ])
            ->recordActions([
                RowActions::withoutMenu([EditTaskAction::make()]),
                ActionGroup::make([
                    TaskResource::copyActions(),
                    EditTaskAction::make(),
                    LinkedRecordActions::detach(),
                    DeleteAction::make(),
                ]),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    LinkedRecordActions::detachBulk(),
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
