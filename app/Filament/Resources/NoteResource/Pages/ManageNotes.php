<?php

declare(strict_types=1);

namespace App\Filament\Resources\NoteResource\Pages;

use App\Filament\Concerns\HasCustomAttributeColumns;
use App\Filament\Concerns\HasNoteHeaderActions;
use App\Filament\Concerns\HasViewSwitcher;
use App\Filament\Resources\NoteResource;
use App\Web\Records\Controllers\RecordPageController;
use Filament\Resources\Pages\ManageRecords;
use Livewire\Attributes\On;
use Relaticle\CustomAttributes\Contracts\TracksPendingValues;

final class ManageNotes extends ManageRecords implements TracksPendingValues
{
    use HasCustomAttributeColumns;
    use HasNoteHeaderActions;
    use HasViewSwitcher;

    protected static string $resource = NoteResource::class;

    protected static string|array $routeMiddleware = 'react.pages:'.RecordPageController::class.',index,notes';

    #[On('ai-write-completed')]
    public function refreshOnAiWrite(): void
    {
        // Filament table auto-refreshes on Livewire re-render
    }
}
